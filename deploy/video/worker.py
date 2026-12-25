#!/usr/bin/env python3
import hashlib
import hmac
import json
import logging
import math
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import threading
import time
from http.cookies import CookieError, SimpleCookie
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer


ROOT = Path(os.environ["VIDEO_ROOT"])
API_KEY = os.environ["VIDEO_API_KEY"]
SIGNING_KEY = bytes.fromhex(os.environ["VIDEO_SIGNING_KEY"])
MAX_UPLOAD = int(os.environ.get("VIDEO_MAX_UPLOAD", 1024**3))
MIN_FREE = 2 * 1024**3
MAX_DURATION = 4 * 3600
COOKIE = "__Secure-XPlayerVideo"
ASSET = r"[a-f0-9]{48}"
UPLOAD = re.compile(rf"/_upload/({ASSET})")
DIRECT = re.compile(rf"/upload/({ASSET})")
SESSION = re.compile(rf"/hls/({ASSET})/session")
MEDIA = re.compile(rf"/hls/({ASSET})/(?:index\.m3u8|segment-[0-9]+\.ts)")
LOCK = threading.Lock()
WAKE = threading.Event()
RESERVED = 0
UPLOADING = set()
CANCELLED = set()
MAX_CHUNK = 16 * 1024**2
PART_TTL = 24 * 3600  # an unfinished direct upload can be continued for this long, the same as its permit
PART_LOCK = threading.Lock()
WRITERS = {}


def valid_token(asset, token):
    match = re.fullmatch(r"([0-9]{1,12})\.([a-f0-9]{64})", token)
    if not match:
        return False
    expires, signature = match.groups()
    remaining = int(expires) - time.time()
    expected = hmac.new(SIGNING_KEY, f"{asset}:{expires}".encode(), hashlib.sha256).hexdigest()
    return 0 < remaining <= 630 and hmac.compare_digest(expected, signature)


def permitted_size(asset, permit):
    """File size the site allowed for this direct upload, or None for a wrong or expired permit."""
    match = re.fullmatch(r"([0-9]{1,12})\.([0-9]{1,13})\.([a-f0-9]{64})", permit)
    if not match:
        return None
    expires, size, signature = match.groups()
    expected = hmac.new(SIGNING_KEY, f"upload:{asset}:{expires}:{size}".encode(), hashlib.sha256).hexdigest()
    return int(size) if time.time() < int(expires) and hmac.compare_digest(expected, signature) else None


def part_directory(asset):
    return ROOT / f".part-{asset}"


def part_received(part):
    try:
        return (part / "input.mp4").stat().st_size
    except OSError:
        return 0


def free_space():
    """Free bytes, less what uploads that are still running have yet to write."""
    waiting = RESERVED
    for part in ROOT.glob(".part-*"):
        try:
            waiting += int((part / "size").read_text()) - part_received(part)
        except (OSError, ValueError):
            continue
    return shutil.disk_usage(ROOT).free - waiting


def remove_old_parts():
    for part in ROOT.glob(".part-*"):
        with PART_LOCK:
            try:
                source = part / "input.mp4"
                changed = (source if source.exists() else part).stat().st_mtime
                if time.time() - changed > PART_TTL and part.name[6:] not in WRITERS:
                    shutil.rmtree(part)
            except OSError:
                logging.exception("Removing unfinished upload %s failed", part.name)


def asset_state(directory):
    if (directory / "hls").is_dir():
        return "ready"
    if (directory / "failed").exists():
        return "failed"
    return "processing" if (directory / "input.mp4").exists() else None


# Instructors compress their videos with Videro Optimizer before uploading, so the server never
# re-encodes: it only splits the file into HLS segments, keeping the uploaded quality as it is.
PLAYABLE_VIDEO = {"h264"}
PLAYABLE_AUDIO = {"aac", "mp3"}


def probe(source):
    data = json.loads(subprocess.check_output(
        ["ffprobe", "-v", "error", "-protocol_whitelist", "file", "-f", "mov",
         "-show_entries", "format=duration:stream=codec_type,codec_name", "-of", "json", str(source)],
        text=True, timeout=30,
    ))
    streams = data.get("streams", [])
    video = next((s.get("codec_name") for s in streams if s.get("codec_type") == "video"), None)
    audio = next((s.get("codec_name") for s in streams if s.get("codec_type") == "audio"), None)
    return float(data.get("format", {}).get("duration") or 0), video, audio


def refusal(duration, video, audio):
    """Why a probed video cannot be published, or None when it can."""
    if not 0 < duration <= MAX_DURATION:
        return "duration"
    if video not in PLAYABLE_VIDEO or (audio is not None and audio not in PLAYABLE_AUDIO):
        return "codec"
    return None


def convert(directory):
    source = directory / "input.mp4"
    with tempfile.TemporaryDirectory(prefix=".work-", dir=ROOT) as temp:
        output = Path(temp)
        try:
            duration, video, audio = probe(source)
            if refusal(duration, video, audio):
                raise ValueError(f"Refused: duration={duration} video={video} audio={audio}; use Videro Optimizer")
            subprocess.run(
                ["ffmpeg", "-nostdin", "-v", "error", "-protocol_whitelist", "file",
                 "-f", "mov", "-i", str(source), "-map", "0:v:0", "-map", "0:a:0?",
                 "-c", "copy", "-f", "hls", "-hls_time", "6",
                 "-hls_playlist_type", "vod", "-hls_segment_filename", str(output / "segment-%05d.ts"),
                 str(output / "index.m3u8")],
                timeout=MAX_DURATION, check=True,
            )
            if not (output / "index.m3u8").is_file() or not list(output.glob("segment-*.ts")):
                raise ValueError("HLS output is empty")
            with LOCK:
                if directory.is_dir():
                    output.chmod(0o750)
                    output.rename(directory / "hls")
                    source.unlink(missing_ok=True)
        except (OSError, ValueError, subprocess.SubprocessError):
            logging.exception("Video conversion failed for %s", directory.name)
            with LOCK:
                if directory.is_dir() and not (directory / "hls").is_dir():
                    (directory / "failed").touch()
                    source.unlink(missing_ok=True)


def process_queue():
    while True:
        WAKE.clear()
        remove_old_parts()
        pending = [path for path in ROOT.iterdir()
                   if re.fullmatch(ASSET, path.name) and asset_state(path) == "processing"]
        if pending:
            for directory in sorted(pending):
                convert(directory)
        else:
            WAKE.wait(15)


class Handler(BaseHTTPRequestHandler):
    def setup(self):
        self.request.settimeout(60)
        super().setup()

    def log_message(self, fmt, *args):
        return

    def respond(self, status, payload=None, cookie=None):
        body = json.dumps(payload).encode() if payload is not None else b""
        self.send_response(status)
        self.send_header("Cache-Control", "no-store")
        if cookie:
            self.send_header("Set-Cookie", cookie)
        if body:
            self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(body)))
        self.end_headers()
        if body:
            self.wfile.write(body)

    def authorized_asset(self):
        match = UPLOAD.fullmatch(self.path)
        if not match:
            self.respond(404)
        elif not hmac.compare_digest(self.headers.get("Authorization", "").encode(),
                                     f"Bearer {API_KEY}".encode()):
            self.respond(403)
        else:
            return ROOT / match[1]
        return None

    def permitted_upload(self):
        """(asset, size) for a direct upload request with a valid permit; answers 403 otherwise."""
        asset = DIRECT.fullmatch(self.path)[1]
        size = permitted_size(asset, self.headers.get("X-Upload-Permit", ""))
        if size is None:
            self.respond(403)
            return None
        return asset, size

    def upload_problem(self, asset, size):
        """(status, answer) that stops a direct upload before it starts, or None."""
        if (ROOT / asset).exists():
            return 409, {"state": "done"}
        if not part_directory(asset).exists():
            if not 1 <= size <= MAX_UPLOAD:
                return 413, {"max": MAX_UPLOAD}
            if free_space() - size < MIN_FREE:
                return 507, {}
        return None

    def discard_body(self, length):
        # Answering while the browser is still sending would reset the connection and lose the answer.
        while length > 0:
            chunk = self.rfile.read(min(length, 256 * 1024))
            if not chunk:
                return
            length -= len(chunk)

    def receive_part(self):
        permitted = self.permitted_upload()
        if permitted is None:
            return
        asset, size = permitted
        length = self.headers.get("Content-Length", "")
        offset = self.headers.get("X-Upload-Offset", "")
        if not (length.isdigit() and offset.isdigit()) or not 1 <= int(length) <= MAX_CHUNK or \
                int(offset) + int(length) > size:
            self.respond(400)
            return
        length, offset = int(length), int(offset)
        part = part_directory(asset)
        writer = object()
        with PART_LOCK:
            problem = self.upload_problem(asset, size)
            if problem is None and part_received(part) != offset:
                problem = 409, {"received": part_received(part)}
            if problem is None:
                if not part.exists():
                    part.mkdir(0o750)
                    (part / "size").write_text(str(size))
                WRITERS[asset] = writer  # a request left over from a dropped connection stops writing here
        if problem:
            self.discard_body(length)
            self.respond(*problem)
            return
        try:
            while length:
                chunk = self.rfile.read(min(length, 256 * 1024))
                if not chunk:
                    return  # connection lost; what arrived is kept and the browser continues after it
                with PART_LOCK:
                    current = WRITERS.get(asset) is writer
                    if current:
                        with (part / "input.mp4").open("ab") as file:
                            file.write(chunk)
                length -= len(chunk)
                if not current:
                    self.discard_body(length)
                    self.respond(409, {"received": part_received(part)})
                    return
            with PART_LOCK:  # released before answering: the site may finish the upload right after the last piece
                if WRITERS.get(asset) is writer:
                    del WRITERS[asset]
            self.respond(200, {"received": part_received(part)})
        except TimeoutError:
            return
        except OSError:
            logging.exception("Direct upload of %s failed", asset)
            self.respond(507, {})
        finally:
            with PART_LOCK:
                if WRITERS.get(asset) is writer:
                    del WRITERS[asset]

    def finish_upload(self, directory):
        """Called by the site when the browser has sent everything: checks the file and queues it."""
        part = part_directory(directory.name)
        source = part / "input.mp4"
        with PART_LOCK:
            done = directory.exists()
            if not done:
                try:
                    complete = part_received(part) == int((part / "size").read_text())
                except (OSError, ValueError):
                    self.respond(404)
                    return
                if not complete or directory.name in WRITERS:
                    self.respond(409, {"received": part_received(part)})
                    return
        if done:  # asked again because the first answer was lost
            try:
                self.respond(200, {"state": asset_state(directory), "duration": int((directory / "duration").read_text())})
            except (OSError, ValueError):
                self.respond(404)
            return
        try:
            duration, video, audio = probe(source)
            reason = refusal(duration, video, audio)
        except subprocess.TimeoutExpired:
            self.respond(503)
            return
        except (OSError, ValueError, subprocess.SubprocessError):
            reason = "file"
        if reason:
            with PART_LOCK:
                shutil.rmtree(part, ignore_errors=True)
            self.respond(422, {"reason": reason})
            return
        seconds = math.ceil(duration)
        with PART_LOCK:
            try:
                (part / "duration").write_text(str(seconds))
                (part / "size").unlink()
                part.rename(directory)
            except OSError:
                if not directory.exists():
                    logging.exception("Finishing upload %s failed", directory.name)
                    self.respond(503)
                    return
        WAKE.set()
        self.respond(200, {"state": "processing", "duration": seconds})

    def do_OPTIONS(self):
        self.respond(204 if DIRECT.fullmatch(self.path) else 404)

    def do_GET(self):
        if DIRECT.fullmatch(self.path):
            permitted = self.permitted_upload()
            if permitted is not None:
                with PART_LOCK:
                    problem = self.upload_problem(*permitted)
                    received = part_received(part_directory(permitted[0]))
                self.respond(*(problem or (200, {"received": received})))
            return
        if self.path == "/_verify":
            match = MEDIA.fullmatch(self.headers.get("X-Original-URI", ""))
            cookies = SimpleCookie()
            try:
                cookies.load(self.headers.get("Cookie", ""))
            except CookieError:
                self.respond(403)
                return
            token = cookies.get(COOKIE)
            self.respond(204 if match and token and valid_token(match[1], token.value) else 403)
            return
        directory = self.authorized_asset()
        if directory is not None:
            state = asset_state(directory)
            if state:
                self.respond(200, {"state": state})
            else:
                self.respond(404)

    def do_POST(self):
        if DIRECT.fullmatch(self.path):
            self.receive_part()
            return
        if UPLOAD.fullmatch(self.path):
            directory = self.authorized_asset()
            if directory is not None:
                self.finish_upload(directory)
            return
        match = SESSION.fullmatch(self.path)
        if not match:
            self.respond(404)
            return
        size = self.headers.get("Content-Length", "")
        if not size.isdigit() or not 1 <= int(size) <= 128:
            self.respond(400)
            return
        token = self.rfile.read(int(size)).decode("ascii", errors="replace")
        if not valid_token(match[1], token):
            self.respond(403)
            return
        ttl = max(1, int(token.split(".", 1)[0]) - int(time.time()))
        path = f"/hls/{match[1]}/"
        self.respond(204, cookie=f"{COOKIE}={token}; Path={path}; Max-Age={ttl}; Secure; HttpOnly; SameSite=Strict")

    def do_PUT(self):
        global RESERVED
        directory = self.authorized_asset()
        if directory is None:
            return
        size = self.headers.get("Content-Length", "")
        if not size.isdigit() or not 1 <= int(size) <= MAX_UPLOAD:
            self.respond(413)
            return
        size = int(size)
        with LOCK:
            enough_space = free_space() - size >= MIN_FREE
            busy = directory in UPLOADING
            if enough_space and not busy:
                RESERVED += size
                UPLOADING.add(directory)
        if busy:
            self.respond(409)
            return
        if not enough_space:
            self.respond(507)
            return
        try:
            with tempfile.TemporaryDirectory(prefix=".upload-", dir=ROOT) as temp:
                staging = Path(temp)
                remaining = size
                with (staging / "input.mp4").open("xb") as file:
                    while remaining:
                        chunk = self.rfile.read(min(remaining, 256 * 1024))
                        if not chunk:
                            self.respond(400)
                            return
                        file.write(chunk)
                        remaining -= len(chunk)
                with LOCK:
                    cancelled = directory in CANCELLED
                    if not cancelled and not directory.exists():
                        staging.chmod(0o750)
                        staging.rename(directory)
                if cancelled:
                    self.respond(409)
                    return
                WAKE.set()
        except OSError:
            logging.exception("Video upload failed")
            self.respond(507)
            return
        finally:
            with LOCK:
                RESERVED -= size
                UPLOADING.remove(directory)
                CANCELLED.discard(directory)
        self.respond(202, {"state": "processing"})

    def do_DELETE(self):
        if DIRECT.fullmatch(self.path):
            permitted = self.permitted_upload()
            if permitted is not None:
                with PART_LOCK:
                    WRITERS.pop(permitted[0], None)
                    shutil.rmtree(part_directory(permitted[0]), ignore_errors=True)
                self.respond(204)
            return
        directory = self.authorized_asset()
        if directory is not None:
            with LOCK:
                if directory in UPLOADING:
                    CANCELLED.add(directory)
                if directory.exists():
                    shutil.rmtree(directory)
            self.respond(204)


if __name__ == "__main__":
    for path in ROOT.iterdir():
        if path.is_dir() and path.name.startswith((".upload-", ".work-")):
            shutil.rmtree(path)
    threading.Thread(target=process_queue, daemon=True).start()
    # Every segment asks for a permit check; the default backlog of 5 stalls viewers for a second or more.
    ThreadingHTTPServer.request_queue_size = 1024
    ThreadingHTTPServer(("127.0.0.1", 9085), Handler).serve_forever()
