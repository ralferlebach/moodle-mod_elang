#!/usr/bin/env python3
# This file is part of Moodle - http://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <http://www.gnu.org/licenses/>.
"""A stand-in for the two Moodle endpoints the load plans use (#51 fixtures).

Answers the content read (webservice/rest/server.php) and the media Range
request (webservice/pluginfile.php) the way a seeded site does, with a dummy
token, and records every request it receives — method, path, whether the
token appeared in the URL and whether in the body — as JSON lines. A second
instance plays a foreign origin: the fixtures prove that it never receives a
request, whatever the content response claims.

Modes for the media URL in the content response:
  same      the stub's own origin (the honest case)
  foreign   another origin (--foreign)
  port      the same host on another port
  redirect  the content read answers 303 to the foreign origin
  badpath   the own origin, but not a mod_elang media path

Usage: stub_moodle.py --port-file F --log F --token T [--mode M] [--foreign URL]
                      [--cues N] [--mediabytes N] [--name NAME]
Loopback only. Never used against, or as, a real site.
"""
import argparse
import json
import threading
import urllib.parse
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

RANGE = 65536


def build_handler(args, lock):
    class Handler(BaseHTTPRequestHandler):
        protocol_version = "HTTP/1.1"

        def log_message(self, *unused):  # Requests go to the JSON log, not stderr.
            return

        def record(self, body):
            entry = {
                "server": args.name,
                "method": self.command,
                "path": self.path,
                "token_in_url": args.token in urllib.parse.unquote(self.path),
                "token_in_body": args.token in body,
            }
            with lock, open(args.log, "a") as log:
                log.write(json.dumps(entry) + "\n")

        def send(self, code, payload, ctype="application/json", headers=None):
            self.send_response(code)
            self.send_header("Content-Type", ctype)
            self.send_header("Content-Length", str(len(payload)))
            for key, value in (headers or {}).items():
                self.send_header(key, value)
            self.end_headers()
            self.wfile.write(payload)

        def body(self):
            length = int(self.headers.get("Content-Length") or 0)
            return self.rfile.read(length).decode("utf-8", "replace") if length else ""

        def do_GET(self):  # noqa: N802 - http.server API
            self.record("")
            if self.path.startswith("/login/index.php"):
                self.send(200, b"login", "text/html")
            else:
                self.send(404, b"{}")

        def do_POST(self):  # noqa: N802 - http.server API
            raw = self.body()
            self.record(raw)
            form = urllib.parse.parse_qs(raw)
            own = f"http://127.0.0.1:{self.server.server_address[1]}"
            if self.path == "/webservice/rest/server.php":
                if args.mode == "redirect":
                    self.send(303, b"", headers={"Location": args.foreign + "/webservice/rest/server.php"})
                    return
                if form.get("wstoken", [""])[0] != args.token:
                    self.send(200, json.dumps({"exception": "moodle_exception", "errorcode": "invalidtoken"}).encode())
                    return
                rest = "5/mod_elang/media/1/lesson.mp4"
                media = {
                    "same": f"{own}/pluginfile.php/{rest}",
                    "foreign": f"{args.foreign}/pluginfile.php/{rest}",
                    "port": f"http://127.0.0.1:{self.server.server_address[1] + 1}/pluginfile.php/{rest}",
                    "badpath": f"{own}/pluginfile.php/5/user/private/0/secret.txt",
                }[args.mode]
                versionid = int(form.get("versionid", ["0"])[0] or 0)
                cues = [{"cuekey": f"c{i}", "gaps": [{"gapkey": f"g{i}"}]} for i in range(1, args.cues + 1)]
                payload = {"versionid": versionid, "status": "published", "mediakind": "file",
                           "mediafileurl": media, "cues": cues}
                self.send(200, json.dumps(payload).encode())
            elif self.path.startswith("/webservice/pluginfile.php/"):
                if form.get("token", [""])[0] != args.token:
                    self.send(200, json.dumps({"error": "invalidtoken"}).encode())
                    return
                self.send(206, b"\0" * RANGE, "video/mp4",
                          {"Content-Range": f"bytes 0-{RANGE - 1}/{args.mediabytes}", "Accept-Ranges": "bytes"})
            elif self.path.startswith("/pluginfile.php/"):
                # A foreign "Moodle" that would happily take a token.
                self.send(206, b"\0" * RANGE, "video/mp4",
                          {"Content-Range": f"bytes 0-{RANGE - 1}/{args.mediabytes}"})
            else:
                self.send(404, b"{}")

    return Handler


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--port-file", required=True)
    parser.add_argument("--log", required=True)
    parser.add_argument("--token", required=True)
    parser.add_argument("--mode", default="same", choices=["same", "foreign", "port", "redirect", "badpath"])
    parser.add_argument("--foreign", default="http://127.0.0.1:9")
    parser.add_argument("--cues", type=int, default=50)
    parser.add_argument("--mediabytes", type=int, default=2097152)
    parser.add_argument("--name", default="target")
    args = parser.parse_args()
    server = ThreadingHTTPServer(("127.0.0.1", 0), build_handler(args, threading.Lock()))
    with open(args.port_file, "w") as handle:
        handle.write(str(server.server_address[1]))
    server.serve_forever()


if __name__ == "__main__":
    main()
