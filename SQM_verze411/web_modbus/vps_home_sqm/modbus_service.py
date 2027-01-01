#!/usr/bin/env python3
"""
Modbus gateway service for NB114.

NB114 connects as TCP client to:
    10.66.66.1:8888

Local PHP application uses this JSON API:
    POST /api/start   {"action":"read_parameter","slave":1,"parameter":660}
    POST /api/start   {"action":"write_parameter","slave":1,"parameter":660,"value":123}
    POST /api/start   {"action":"read_record","slave":1,"index":20}
    POST /api/start   {"action":"measure","slave":1}
    POST /api/start   {"action":"raw","slave":1,"hex":"01 04 ..."}
    GET  /api/status?id=<job_id>
    POST /api/cancel {"id":"<job_id>"}
    GET  /api/health

The API listens only on 127.0.0.1:8889. It is not exposed to the Internet.
No communication history is persisted by this service.
Completed record jobs return all 31 register values; PHP should persist
only registers 30001..30031, as requested.
"""

import json
import socket
import threading
import time
import uuid
from datetime import datetime, timedelta, timezone
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlparse

MODBUS_HOST = "10.66.66.1"
MODBUS_PORT = 8888
API_HOST = "127.0.0.1"
API_PORT = 8889

SLAVE_MIN = 1
SLAVE_MAX = 15
RESPONSE_TIMEOUT = 10.0
MEASURE_POLL_SECONDS = 2.0
MEASURE_TIMEOUT_SECONDS = 60.0
RECORD_REGISTER_COUNT = 31

connection_lock = threading.Lock()
state_lock = threading.Lock()
modbus_socket = None
modbus_peer = None
jobs = {}


class ModbusError(Exception):
    pass


class JobCancelled(Exception):
    pass


def crc16_modbus(data):
    crc = 0xFFFF
    for byte in data:
        crc ^= byte
        for _ in range(8):
            if crc & 1:
                crc = (crc >> 1) ^ 0xA001
            else:
                crc >>= 1
    return crc & 0xFFFF


def make_frame(payload):
    crc = crc16_modbus(payload)
    return payload + bytes((crc & 0xFF, (crc >> 8) & 0xFF))


def check_crc(frame):
    if len(frame) < 4:
        raise ModbusError("Přijatý rámec je příliš krátký.")
    expected = crc16_modbus(frame[:-2])
    received = frame[-2] | (frame[-1] << 8)
    if expected != received:
        raise ModbusError(
            f"Chyba CRC: přijato {received:04X}, vypočteno {expected:04X}."
        )


def set_job(job_id, **changes):
    with state_lock:
        job = jobs.get(job_id)
        if job is not None:
            job.update(changes)
            job["updated"] = time.time()


def get_job(job_id):
    with state_lock:
        job = jobs.get(job_id)
        if job is None:
            return None
        result = dict(job)
        result.pop("_cancel_event", None)
        return result


def get_cancel_event(job_id):
    with state_lock:
        job = jobs.get(job_id)
        return job.get("_cancel_event") if job else None


def check_cancel(job_id):
    event = get_cancel_event(job_id)
    if event is not None and event.is_set():
        raise JobCancelled("Operace byla přerušena uživatelem.")


def modbus_listener():
    global modbus_socket, modbus_peer

    server = socket.socket(socket.AF_INET, socket.SOCK_STREAM)
    server.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
    server.bind((MODBUS_HOST, MODBUS_PORT))
    server.listen(1)

    print(f"[Modbus] Naslouchám na {MODBUS_HOST}:{MODBUS_PORT}", flush=True)

    while True:
        conn, peer = server.accept()
        conn.settimeout(None)

        with connection_lock:
            old = modbus_socket
            modbus_socket = conn
            modbus_peer = peer

        if old is not None:
            try:
                old.close()
            except OSError:
                pass

        print(f"[Modbus] NB114 připojeno: {peer[0]}:{peer[1]}", flush=True)


def receive_exact(sock, count, deadline):
    data = bytearray()
    while len(data) < count:
        remaining = deadline - time.monotonic()
        if remaining <= 0:
            raise ModbusError("Timeout: zařízení včas neodpovědělo.")

        sock.settimeout(remaining)
        try:
            part = sock.recv(count - len(data))
        except socket.timeout:
            raise ModbusError("Timeout: zařízení včas neodpovědělo.")
        except OSError as exc:
            raise ModbusError(f"Chyba TCP spojení: {exc}")

        if not part:
            raise ModbusError("NB114 ukončilo TCP spojení.")
        data.extend(part)

    return bytes(data)


def transact(frame, slave, function, expected_data_bytes=None,
             timeout=RESPONSE_TIMEOUT):
    with connection_lock:
        sock = modbus_socket
        if sock is None:
            raise ModbusError("NB114 není připojeno k VPS.")

        deadline = time.monotonic() + timeout
        print(f"[Modbus TX] {frame.hex(' ').upper()}", flush=True)

        try:
            sock.sendall(frame)
            header = receive_exact(sock, 2, deadline)
            response_slave, response_function = header

            if response_slave != slave:
                raise ModbusError(
                    f"Odpověď má adresu {response_slave}, očekávána {slave}."
                )

            if response_function == (function | 0x80):
                tail = receive_exact(sock, 3, deadline)
                response = header + tail
                check_crc(response)
                raise ModbusError(
                    f"Modbus výjimka zařízení: kód 0x{response[2]:02X}."
                )

            if response_function != function:
                raise ModbusError(
                    f"Odpověď má funkci 0x{response_function:02X}, "
                    f"očekávána 0x{function:02X}."
                )

            if function in (0x01, 0x02, 0x03, 0x04):
                byte_count = receive_exact(sock, 1, deadline)
                tail = receive_exact(sock, byte_count[0] + 2, deadline)
                response = header + byte_count + tail
                if (expected_data_bytes is not None
                        and byte_count[0] != expected_data_bytes):
                    raise ModbusError(
                        f"Odpověď obsahuje {byte_count[0]} datových bajtů, "
                        f"očekáváno {expected_data_bytes}."
                    )
            else:
                response = header + receive_exact(sock, 6, deadline)

            check_crc(response)
            print(f"[Modbus RX] {response.hex(' ').upper()}", flush=True)
            return response

        except (OSError, ModbusError):
            # Po chybě rámcování/transportu je bezpečnější spojení obnovit.
            # Listener přijme nové spojení od NB114 po jeho reconnectu.
            try:
                sock.shutdown(socket.SHUT_RDWR)
            except OSError:
                pass
            try:
                sock.close()
            except OSError:
                pass
            if modbus_socket is sock:
                globals()["modbus_socket"] = None
                globals()["modbus_peer"] = None
            raise


def read_registers(slave, address, count):
    payload = bytes((
        slave, 0x04,
        (address >> 8) & 0xFF, address & 0xFF,
        (count >> 8) & 0xFF, count & 0xFF
    ))
    response = transact(
        make_frame(payload), slave, 0x04,
        expected_data_bytes=count * 2
    )
    data = response[3:-2]
    return [
        (data[i] << 8) | data[i + 1]
        for i in range(0, len(data), 2)
    ], response


def read_registers_function(slave, function, address, count):
    payload = bytes((
        slave, function,
        (address >> 8) & 0xFF, address & 0xFF,
        (count >> 8) & 0xFF, count & 0xFF
    ))
    response = transact(
        make_frame(payload), slave, function,
        expected_data_bytes=count * 2
    )
    data = response[3:-2]
    return [
        (data[i] << 8) | data[i + 1]
        for i in range(0, len(data), 2)
    ], response


def write_single_register(slave, address, value):
    payload = bytes((
        slave, 0x06,
        (address >> 8) & 0xFF, address & 0xFF,
        (value >> 8) & 0xFF, value & 0xFF
    ))
    return transact(make_frame(payload), slave, 0x06)


def write_multiple_registers(slave, address, values):
    data = b"".join(int(value).to_bytes(2, "big") for value in values)
    count = len(values)
    payload = bytes((
        slave, 0x10,
        (address >> 8) & 0xFF, address & 0xFF,
        (count >> 8) & 0xFF, count & 0xFF,
        len(data)
    )) + data
    return transact(make_frame(payload), slave, 0x10)


def frame_info(frame):
    return {
        "hex": frame.hex(" ").upper(),
        "bytes": len(frame),
    }


def validate_slave(value):
    slave = int(value)
    if not SLAVE_MIN <= slave <= SLAVE_MAX:
        raise ValueError("Adresa zařízení musí být v rozsahu 1 až 15.")
    return slave


def run_job(job_id, params):
    try:
        action = params.get("action")
        slave = validate_slave(params.get("slave", 1))
        frames = []

        set_job(job_id, status="running", message="Operace zahájena.",
                action=action, slave=slave)

        if action == "read_parameter":
            parameter = int(params["parameter"])
            if not 0 <= parameter <= 65535:
                raise ValueError("Adresa parametru musí být 0 až 65535.")

            check_cancel(job_id)
            frames.append(frame_info(write_single_register(slave, 0x0033, parameter)))
            check_cancel(job_id)
            frames.append(frame_info(write_single_register(slave, 0x003B, 12)))
            check_cancel(job_id)
            values, response = read_registers(slave, 0x0034, 1)
            frames.append(frame_info(response))
            result = {"parameter": parameter, "value": values[0]}

        elif action == "write_parameter":
            parameter = int(params["parameter"])
            value = int(params["value"])
            if not 0 <= parameter <= 65535:
                raise ValueError("Adresa parametru musí být 0 až 65535.")
            if not 0 <= value <= 255:
                raise ValueError("Hodnota parametru musí být 0 až 255.")

            check_cancel(job_id)
            frames.append(frame_info(
                write_multiple_registers(slave, 0x0033, [parameter, value])
            ))
            check_cancel(job_id)
            frames.append(frame_info(write_single_register(slave, 0x003B, 13)))
            result = {"parameter": parameter, "value": value, "written": True}

        elif action == "read_record":
            index = int(params["index"])
            if not 0 <= index <= 65535:
                raise ValueError("Index záznamu musí být 0 až 65535.")

            check_cancel(job_id)
            frames.append(frame_info(write_single_register(slave, 0x003C, index)))
            check_cancel(job_id)
            values, response = read_registers(slave, 0x0000, RECORD_REGISTER_COUNT)
            frames.append(frame_info(response))
            result = {
                "record_index": index,
                "register_start": 30001,
                "register_count": len(values),
                "registers": values,
                "stored_register_count": 27,
            }

        elif action == "set_timezone":
            mode = str(params.get("mode", ""))
            if mode not in ("winter", "summer"):
                raise ValueError("Neplatná volba časové zóny.")
            command = 10 if mode == "winter" else 11
            check_cancel(job_id)
            response = write_single_register(slave, 0x003B, command)
            frames.append(frame_info(response))
            result = {"mode": mode, "command": command}

        elif action == "read_last_index":
            check_cancel(job_id)
            values, response = read_registers(slave, 0x0027, 1)
            frames.append(frame_info(response))
            result = {"last_index": values[0]}

        elif action == "set_device_time":
            # Nejprve zjistíme aktuální UTC posun zařízení z registru 30039.
            check_cancel(job_id)
            clock_values, response = read_registers(slave, 0x0020, 7)
            frames.append(frame_info(response))
            zone_register = clock_values[6]
            offset_byte = zone_register & 0xFF
            utc_offset_hours = (offset_byte if offset_byte < 128
                                else offset_byte - 256)
            if not -12 <= utc_offset_hours <= 12:
                raise ValueError(
                    f"Zařízení vrátilo neplatný UTC posun: {utc_offset_hours} h."
                )

            # Zařízení ukládá místní čas. Převod provedeme z jednoho
            # okamžiku UTC, aby se hodnoty nepřelomily přes sekundu.
            server_utc_dt = datetime.now(timezone.utc).replace(microsecond=0)
            device_tz = timezone(timedelta(hours=utc_offset_hours))
            device_local_dt = server_utc_dt.astimezone(device_tz)
            values = [
                device_local_dt.year,
                device_local_dt.month,
                device_local_dt.day,
                device_local_dt.hour,
                device_local_dt.minute,
                device_local_dt.second,
                1,  # příkaz: nastavit čas; den týdne dopočítá zařízení
            ]

            check_cancel(job_id)
            response = write_multiple_registers(slave, 0x0035, values)
            frames.append(frame_info(response))
            result = {
                "device_local": device_local_dt.strftime("%Y-%m-%d %H:%M:%S"),
                "utc_offset_hours": utc_offset_hours,
                "server_utc": server_utc_dt.strftime("%Y-%m-%d %H:%M:%S UTC"),
                "written": True,
            }

        elif action == "read_device_time":
            check_cancel(job_id)
            values, response = read_registers(slave, 0x0020, 7)
            frames.append(frame_info(response))

            year, month, day, hour, minute, second = values[:6]
            zone_register = values[6]
            offset_byte = zone_register & 0xFF
            utc_offset_hours = offset_byte if offset_byte < 128 else offset_byte - 256

            try:
                device_tz = timezone(timedelta(hours=utc_offset_hours))
                device_local_dt = datetime(
                    year, month, day, hour, minute, second, tzinfo=device_tz
                )
            except (ValueError, OverflowError) as exc:
                raise ValueError(f"Zařízení vrátilo neplatný datum nebo čas: {exc}")

            server_local_dt = datetime.now().astimezone()
            device_utc_dt = device_local_dt.astimezone(timezone.utc)
            server_utc_dt = server_local_dt.astimezone(timezone.utc)
            difference_seconds = int((device_utc_dt - server_utc_dt).total_seconds())

            result = {
                "device_local": device_local_dt.strftime("%Y-%m-%d %H:%M:%S"),
                "device_utc": device_utc_dt.strftime("%Y-%m-%d %H:%M:%S UTC"),
                "utc_offset_hours": utc_offset_hours,
                "server_local": server_local_dt.strftime("%Y-%m-%d %H:%M:%S"),
                "server_timezone": server_local_dt.tzname() or str(server_local_dt.utcoffset()),
                "server_utc": server_utc_dt.strftime("%Y-%m-%d %H:%M:%S UTC"),
                "difference_seconds": difference_seconds,
                "weekday": (zone_register >> 8) & 0xFF,
            }

        elif action == "measure":
            check_cancel(job_id)
            frames.append(frame_info(write_single_register(slave, 0x003B, 9)))
            set_job(job_id, message="Měření spuštěno.", frames=frames)

            start = time.monotonic()
            while True:
                check_cancel(job_id)
                elapsed = time.monotonic() - start
                if elapsed >= MEASURE_TIMEOUT_SECONDS:
                    raise ModbusError("Měření nebylo dokončeno do 60 sekund.")

                status_values, response = read_registers(slave, 0x001F, 1)
                frames.append(frame_info(response))
                status = status_values[0]
                remaining = status & 0x00FF
                upper = (status >> 8) & 0x00FF

                set_job(
                    job_id,
                    message="Měření probíhá.",
                    measure_status=status,
                    measure_lsb=remaining,
                    measure_upper=upper,
                    elapsed_seconds=round(elapsed, 1),
                    frames=list(frames),
                )

                if remaining == 0:
                    check_cancel(job_id)
                    values, response = read_registers(
                        slave, 0x0000, RECORD_REGISTER_COUNT
                    )
                    frames.append(frame_info(response))
                    result = {
                        "record_index": values[0],
                        "register_start": 30001,
                        "register_count": len(values),
                        "registers": values,
                        "stored_register_count": 27,
                        "measure_status": status,
                    }
                    break

                wait_until = time.monotonic() + MEASURE_POLL_SECONDS
                while time.monotonic() < wait_until:
                    check_cancel(job_id)
                    time.sleep(0.1)

        elif action == "raw":
            function = int(params["function"])
            address = int(params["address"])
            if function not in (3, 4, 6, 16):
                raise ValueError("Povolené funkce jsou 03, 04, 06 a 10.")
            if not 0 <= address <= 65535:
                raise ValueError("Adresa musí být 0 až 65535.")

            check_cancel(job_id)
            if function in (3, 4):
                count = int(params["count"])
                if not 1 <= count <= 125 or address + count > 65536:
                    raise ValueError("Počet registrů musí být 1 až 125 a rozsah adres platný.")
                payload = bytes((slave, function,
                    (address >> 8) & 0xFF, address & 0xFF,
                    (count >> 8) & 0xFF, count & 0xFF))
                request = make_frame(payload)
                values, response = read_registers_function(slave, function, address, count)
                result = {"function": function, "address": address,
                          "count": count, "values": values,
                          "request": frame_info(request),
                          "response": frame_info(response)}
            elif function == 6:
                values = params.get("values")
                if not isinstance(values, list) or len(values) != 1:
                    raise ValueError("Funkce 06 vyžaduje právě jednu hodnotu.")
                value = int(values[0])
                if not 0 <= value <= 65535:
                    raise ValueError("Hodnota musí být 0 až 65535.")
                payload = bytes((slave, 6, (address >> 8) & 0xFF,
                                 address & 0xFF, (value >> 8) & 0xFF, value & 0xFF))
                request = make_frame(payload)
                response = write_single_register(slave, address, value)
                result = {"function": function, "address": address,
                          "values": [value], "request": frame_info(request),
                          "response": frame_info(response)}
            else:
                values = params.get("values")
                if not isinstance(values, list) or not 1 <= len(values) <= 123:
                    raise ValueError("Funkce 10 vyžaduje 1 až 123 hodnot.")
                if address + len(values) > 65536:
                    raise ValueError("Rozsah registrů překračuje adresu 65535.")
                values = [int(v) for v in values]
                if any(v < 0 or v > 65535 for v in values):
                    raise ValueError("Každá hodnota musí být 0 až 65535.")
                payload = bytes((slave, 16, (address >> 8) & 0xFF,
                                 address & 0xFF, (len(values) >> 8) & 0xFF,
                                 len(values) & 0xFF, len(values) * 2))
                payload += b"".join(v.to_bytes(2, "big") for v in values)
                request = make_frame(payload)
                response = write_multiple_registers(slave, address, values)
                result = {"function": function, "address": address,
                          "values": values, "request": frame_info(request),
                          "response": frame_info(response)}

            tx_info = frame_info(request)
            tx_info["label"] = "TX"
            rx_info = frame_info(response)
            rx_info["label"] = "RX"
            frames.extend([tx_info, rx_info])
        else:
            raise ValueError(f"Neznámá operace: {action}")

        set_job(job_id, status="completed", message="Operace dokončena.",
                result=result, frames=frames, finished=time.time())

    except JobCancelled as exc:
        set_job(job_id, status="cancelled", message=str(exc),
                finished=time.time())
    except Exception as exc:
        set_job(job_id, status="error", message=str(exc),
                finished=time.time())


def create_job(params):
    job_id = uuid.uuid4().hex
    event = threading.Event()
    job = {
        "id": job_id,
        "status": "queued",
        "message": "Požadavek zařazen.",
        "created": time.time(),
        "updated": time.time(),
        "action": params.get("action"),
        "frames": [],
        "_cancel_event": event,
    }
    with state_lock:
        jobs[job_id] = job

    thread = threading.Thread(target=run_job, args=(job_id, params), daemon=True)
    thread.start()
    return job_id


class APIHandler(BaseHTTPRequestHandler):
    server_version = "ModbusGateway/1.0"

    def log_message(self, fmt, *args):
        # Bez HTTP access logu do konzole; historie komunikace se nearchivuje.
        return

    def send_json(self, status, payload):
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(body)

    def read_json(self):
        length = int(self.headers.get("Content-Length", "0"))
        if length <= 0 or length > 65536:
            raise ValueError("Neplatná délka požadavku.")
        return json.loads(self.rfile.read(length).decode("utf-8"))

    def do_GET(self):
        parsed = urlparse(self.path)

        if parsed.path == "/api/health":
            with connection_lock:
                connected = modbus_socket is not None
                peer = modbus_peer
            self.send_json(200, {
                "ok": True,
                "modbus_connected": connected,
                "modbus_peer": (
                    f"{peer[0]}:{peer[1]}" if peer else None
                ),
            })
            return

        if parsed.path == "/api/status":
            job_id = parse_qs(parsed.query).get("id", [None])[0]
            job = get_job(job_id) if job_id else None
            if job is None:
                self.send_json(404, {"error": "Úloha nebyla nalezena."})
            else:
                self.send_json(200, job)
            return

        self.send_json(404, {"error": "Neznámá cesta."})

    def do_POST(self):
        parsed = urlparse(self.path)

        try:
            data = self.read_json()

            if parsed.path == "/api/start":
                if not isinstance(data, dict):
                    raise ValueError("Očekáván JSON objekt.")
                if not data.get("action"):
                    raise ValueError("Chybí typ operace.")

                with state_lock:
                    active = [
                        job for job in jobs.values()
                        if job["status"] in ("queued", "running")
                    ]
                if active:
                    self.send_json(409, {
                        "error": "Jiná operace právě probíhá.",
                        "active_job": active[0]["id"],
                    })
                    return

                job_id = create_job(data)
                self.send_json(202, {"id": job_id, "status": "queued"})
                return

            if parsed.path == "/api/cancel":
                job_id = data.get("id")
                event = get_cancel_event(job_id)
                job = get_job(job_id) if job_id else None
                if event is None or job is None:
                    self.send_json(404, {"error": "Úloha nebyla nalezena."})
                    return
                if job["status"] in ("queued", "running"):
                    event.set()
                    self.send_json(200, {"ok": True, "message": "Přerušení vyžádáno."})
                else:
                    self.send_json(409, {"error": "Úloha již neběží."})
                return

            self.send_json(404, {"error": "Neznámá cesta."})

        except (ValueError, KeyError, json.JSONDecodeError) as exc:
            self.send_json(400, {"error": str(exc)})


def main():
    listener = threading.Thread(target=modbus_listener, daemon=True)
    listener.start()

    httpd = ThreadingHTTPServer((API_HOST, API_PORT), APIHandler)
    print(f"[API] Lokální API naslouchá na http://{API_HOST}:{API_PORT}", flush=True)
    print("[API] Dostupné pouze lokálně na VPS.", flush=True)

    try:
        httpd.serve_forever()
    except KeyboardInterrupt:
        print("\nUkončuji službu...", flush=True)
    finally:
        httpd.server_close()


if __name__ == "__main__":
    main()
