"""Serve only the landing preview and its public animation assets."""
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import unquote, urlsplit

REPO = Path(__file__).resolve().parents[2]
PUBLIC = REPO / "public"
DESIGN = REPO / ".superdesign"


class Preview(SimpleHTTPRequestHandler):
    def translate_path(self, path):
        requested = unquote(urlsplit(path).path)
        if requested in ("/", "/modelo-isometrico.html"):
            return str(DESIGN / "modelo-isometrico.html")
        if requested == "/modelo-isometrico.css":
            return str(DESIGN / "modelo-isometrico.css")
        if requested == "/modelo-isometrico-demo.js":
            return str(DESIGN / "modelo-isometrico-demo.js")
        if requested.startswith("/godot/patio/") or requested.startswith("/imagens/"):
            root = PUBLIC / ("godot/patio" if requested.startswith("/godot/") else "imagens")
            target = (PUBLIC / requested.lstrip("/")).resolve()
            if target.is_relative_to(root.resolve()) and target.is_file():
                return str(target)
        return str(DESIGN / ".unavailable")

    def log_message(self, format, *args):
        pass


if __name__ == "__main__":
    print("Prévia disponível em http://127.0.0.1:8016/", flush=True)
    ThreadingHTTPServer(("127.0.0.1", 8016), Preview).serve_forever()
