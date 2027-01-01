"""Local, one-time desktop OAuth helper. Never sends email. Python standard library only."""
import base64
import getpass
import hashlib
import http.server
import json
import os
from pathlib import Path
import secrets
import subprocess
import sys
import time
import urllib.parse
import urllib.request
import webbrowser

SCOPE = "https://www.googleapis.com/auth/gmail.send"


def main():
    client = input("Desktop OAuth client ID: ").strip()
    secret = getpass.getpass("Desktop OAuth client secret (hidden): ")
    sender = input("Approved sender Google account email: ").strip()
    destination = Path(input("New PRIVATE output file outside the repository (absolute path): ").strip()).resolve()
    repository = Path(__file__).resolve().parents[1]
    if destination == repository or repository in destination.parents or destination.exists():
        raise ValueError("Use a new private file outside the repository.")
    state = secrets.token_urlsafe(32)
    verifier = secrets.token_urlsafe(64)
    challenge = base64.urlsafe_b64encode(hashlib.sha256(verifier.encode()).digest()).rstrip(b"=").decode()
    result = {}

    class Callback(http.server.BaseHTTPRequestHandler):
        def log_message(self, *args):
            pass  # Never log authorization codes or callback URLs.

        def do_GET(self):
            parsed = urllib.parse.urlparse(self.path)
            query = urllib.parse.parse_qs(parsed.query)
            valid = parsed.path == "/callback" and secrets.compare_digest(query.get("state", [""])[0], state)
            if valid:
                result.update(query)
            self.send_response(200 if valid else 400)
            self.send_header("Content-Type", "text/plain")
            self.send_header("Cache-Control", "no-store")
            self.send_header("Referrer-Policy", "no-referrer")
            self.end_headers()
            self.wfile.write(b"Return to the local terminal. No tokens are displayed here.")

    with http.server.HTTPServer(("127.0.0.1", 0), Callback) as server:
        server.timeout = 1
        redirect = f"http://127.0.0.1:{server.server_port}/callback"
        url = "https://accounts.google.com/o/oauth2/v2/auth?" + urllib.parse.urlencode({
            "client_id": client, "redirect_uri": redirect, "response_type": "code",
            "scope": SCOPE, "access_type": "offline", "prompt": "consent select_account",
            "include_granted_scopes": "false", "state": state, "code_challenge": challenge,
            "code_challenge_method": "S256", "login_hint": sender,
        })
        webbrowser.open(url)
        print("Approve only the selected sender account in the browser. Waiting up to five minutes.")
        deadline = time.monotonic() + 300
        while not result and time.monotonic() < deadline:
            server.handle_request()
    if "code" not in result or result.get("error"):
        raise ValueError("Authorization cancelled, rejected or expired.")
    payload = urllib.parse.urlencode({"client_id": client, "client_secret": secret,
        "code": result["code"][0], "grant_type": "authorization_code", "redirect_uri": redirect,
        "code_verifier": verifier}).encode()
    request = urllib.request.Request("https://oauth2.googleapis.com/token", data=payload)
    with urllib.request.urlopen(request, timeout=20) as response:
        tokens = json.load(response)
    if set(tokens.get("scope", "").split()) != {SCOPE} or not tokens.get("refresh_token"):
        raise ValueError("Expected only gmail.send and a refresh token; revoke this grant and try again.")
    # Create empty first, restrict its ACL/mode, then write secrets. Never print them.
    fd = os.open(destination, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    try:
        if os.name == "nt":
            principal = subprocess.check_output(["whoami"], text=True).strip()
            subprocess.run(["icacls", str(destination), "/inheritance:r", "/grant:r", principal + ":F"], check=True, capture_output=True)
        with os.fdopen(fd, "w", encoding="utf-8") as output:
            fd = None
            json.dump({"GMAIL_CLIENT_ID": client, "GMAIL_CLIENT_SECRET": secret,
                "GMAIL_REFRESH_TOKEN": tokens["refresh_token"], "GMAIL_SENDER_EMAIL": sender}, output)
    except Exception:
        destination.unlink(missing_ok=True)
        raise
    finally:
        if fd is not None:
            os.close(fd)
    print("OAuth secrets saved privately. Copy them into Render environment secrets, then securely remove this file.")


if __name__ == "__main__":
    try:
        main()
    except Exception:
        print("OAuth setup failed. No secrets or provider response are printed. Review account/client settings locally.", file=sys.stderr)
        sys.exit(1)
