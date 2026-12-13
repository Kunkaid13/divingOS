"""Read-only probe of a Scubapro/Uwatec Smart-family computer (Mantis) over the
USB serial cradle. Mirrors libdivecomputer's uwatec_smart serial transport.

    python mantis_probe.py COM5 [--dump out.bin]
"""
import struct
import sys
import time

import serial

ACK, OK = 0x11, 0x01
CMD_MODEL, CMD_HARDWARE, CMD_SOFTWARE, CMD_SERIAL, CMD_DEVTIME = 0x10, 0x11, 0x13, 0x14, 0x1A
CMD_HANDSHAKE1, CMD_HANDSHAKE2, CMD_DATA, CMD_SIZE = 0x1B, 0x1C, 0xC4, 0xC6


def xor(data, init=0):
    for b in data:
        init ^= b
    return init


class Smart:
    def __init__(self, port):
        self.s = serial.Serial(port, 57600, bytesize=8, parity="N", stopbits=1, timeout=5)
        self.s.reset_input_buffer()
        self.s.reset_output_buffer()

    def read_exact(self, n):
        buf = self.s.read(n)
        if len(buf) != n:
            raise IOError(f"timeout: wanted {n} bytes, got {len(buf)}")
        return buf

    def send(self, cmd, data=b""):
        packet = bytearray([0xFF, 0xFF, 0xFF, 0xA6, 0x59, 0xBD, 0xC2, len(data) + 1, 0, 0, 0, cmd]) + data
        packet.append(xor(packet[7:]))
        self.s.write(packet)
        echo = self.read_exact(len(packet) + 1)
        if echo[:-1] != packet:
            raise IOError(f"bad echo {echo.hex()}")
        if echo[-1] != ACK:
            raise IOError(f"bad ack {echo[-1]:02x}")

    def receive(self, cmd, size, progress=None):
        out = bytearray()
        while len(out) < size:
            header = self.read_exact(5)
            length = struct.unpack("<I", header[:4])[0]
            if length < 1 or len(out) + length - 1 > size or header[4] != cmd:
                raise IOError(f"bad header {header.hex()}")
            data = self.read_exact(length - 1)
            csum = self.read_exact(1)[0]
            if csum != xor(data, xor(header)):
                raise IOError("bad checksum")
            out += data
            if progress:
                progress(len(out), size)
        return bytes(out)

    def transfer(self, cmd, data=b"", size=1):
        self.send(cmd, data)
        return self.receive(cmd, size)


def main():
    port = sys.argv[1] if len(sys.argv) > 1 else "COM5"
    dump_path = sys.argv[sys.argv.index("--dump") + 1] if "--dump" in sys.argv else None

    dc = Smart(port)
    if dc.transfer(CMD_HANDSHAKE1)[0] != OK:
        raise IOError("handshake 1 refused")
    if dc.transfer(CMD_HANDSHAKE2, bytes([0x10, 0x27, 0, 0]))[0] != OK:
        raise IOError("handshake 2 refused")

    model = dc.transfer(CMD_MODEL)[0]
    hardware = dc.transfer(CMD_HARDWARE)[0]
    software = dc.transfer(CMD_SOFTWARE)[0]
    serial_no = struct.unpack("<I", dc.transfer(CMD_SERIAL, size=4))[0]
    devtime = struct.unpack("<I", dc.transfer(CMD_DEVTIME, size=4))[0]
    print(f"model=0x{model:02x} hardware=0x{hardware:02x} firmware={software >> 4}{software & 0xF} serial={serial_no} devtime={devtime} (half-seconds)")

    params = struct.pack("<I", 0) + bytes([0x10, 0x27, 0, 0])  # timestamp 0 = all dives
    length = struct.unpack("<I", dc.transfer(CMD_SIZE, params, 4))[0]
    print(f"dive memory: {length} bytes")
    if not dump_path or length == 0:
        return

    total = struct.unpack("<I", dc.transfer(CMD_DATA, params, 4))[0]
    if total != length + 4:
        raise IOError(f"size mismatch {total} vs {length + 4}")
    started = time.time()
    last = [0]

    def progress(done, size):
        if done - last[0] >= 8192 or done == size:
            last[0] = done
            print(f"  {done}/{size} bytes ({done * 100 // size}%)", flush=True)

    data = dc.receive(CMD_DATA, length, progress)
    with open(dump_path, "wb") as f:
        f.write(struct.pack("<BBBI", model, hardware, software, serial_no))
        f.write(struct.pack("<I", devtime))
        f.write(struct.pack("<d", started))
        f.write(data)
    dives = data.count(bytes([0xA5, 0xA5, 0x5A, 0x5A]))
    print(f"saved {len(data)} bytes, {dives} dive headers, in {time.time() - started:.1f}s -> {dump_path}")


if __name__ == "__main__":
    main()
