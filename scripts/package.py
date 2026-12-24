"""Packs dist/ for the server: out/site plus out/manifest.json with a checksum of every file."""

import hashlib
import json
import os
import shutil
import sys
from pathlib import Path

root = Path(__file__).resolve().parent.parent
dist, out = root / "dist", root / "out"
if not (dist / "index.html").is_file() or not (dist / "panel/index.php").is_file():
    sys.exit("dist/ is not a complete build")

shutil.rmtree(out, ignore_errors=True)
shutil.copytree(dist, out / "site")
# never published: live data and things that belong to the server (panel/update.php skips them too)
for name in ("panel/data", "uploads", "api"):
    shutil.rmtree(out / "site" / name, ignore_errors=True)
(out / "site/panel/setup-key.php").unlink(missing_ok=True)

files = {
    p.relative_to(out / "site").as_posix(): hashlib.sha256(p.read_bytes()).hexdigest()
    for p in sorted((out / "site").rglob("*"))
    if p.is_file()
}
manifest = {"commit": os.environ.get("GITHUB_SHA", ""), "files": files}
(out / "manifest.json").write_text(json.dumps(manifest, indent=1), encoding="utf-8")
# keep the files byte for byte as they were built
(out / ".gitattributes").write_text("* -text\n", encoding="utf-8")
print(f"{len(files)} files packed")
