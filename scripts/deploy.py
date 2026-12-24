"""Uploads dist/ to the web server over encrypted FTP. Run by .github/workflows/deploy.yml.

It only adds and replaces files. It never deletes site files, and it never touches PROTECTED.
Each file is uploaded under a temporary name, its size is checked, and only then it replaces the
old one, so a broken connection cannot leave half a file on the live site.
"""

import ftplib
import os
import ssl
import sys
from pathlib import Path

DIST = Path(__file__).resolve().parent.parent / "dist"
PROTECTED = (
    "panel/data/",  # logins, settings, messages, Google connection
    "panel/setup-key.php",
    "uploads/",  # photos added in the panel
    "api/",  # contact form
)
# Skipped when the server already has a file of the same size (bundles have a hash in their name)
HEAVY = (".mp4", ".jpg", ".jpeg", ".png", ".webp")


class FTPS(ftplib.FTP_TLS):
    """FTP over TLS that reuses the TLS session for data connections, which many servers require."""

    def ntransfercmd(self, cmd, rest=None):
        conn, size = ftplib.FTP.ntransfercmd(self, cmd, rest)
        if self._prot_p:
            conn = self.context.wrap_socket(conn, server_hostname=self.host, session=self.sock.session)
        return conn, size


def connect():
    missing = [n for n in ("FTP_HOST", "FTP_USER", "FTP_PASSWORD") if not os.environ.get(n)]
    if missing:
        sys.exit(f"Missing GitHub secrets: {', '.join(missing)}")
    context = ssl.create_default_context(cafile=os.environ.get("FTP_CA_FILE"))
    context.maximum_version = ssl.TLSVersion.TLSv1_2  # session reuse is dependable here
    ftp = FTPS(context=context, timeout=60)
    ftp.connect(os.environ["FTP_HOST"].strip(), int(os.environ.get("FTP_PORT") or 21))
    ftp.login(os.environ["FTP_USER"].strip(), os.environ["FTP_PASSWORD"])
    ftp.prot_p()
    ftp.voidcmd("TYPE I")
    return ftp


def remote_size(ftp, path):
    try:
        return ftp.size(path)
    except ftplib.error_perm:
        return None


def order(rel):
    """Bundles and pictures first, then the panel's code, pages last."""
    if rel.endswith(".html"):
        return 2
    return 0 if rel.startswith("_astro/") or rel.endswith(HEAVY) else 1


def main():
    if not (DIST / "index.html").is_file() or not (DIST / "panel/index.php").is_file():
        sys.exit("dist/ is not a complete build")
    files = [p.relative_to(DIST).as_posix() for p in DIST.rglob("*") if p.is_file()]
    files = sorted((f for f in files if not f.startswith(PROTECTED)), key=lambda f: (order(f), f))

    ftp = connect()
    # the main hosting account sees the whole disk; an account made just for the site starts inside it
    for folder in (os.environ.get("FTP_DIR") or "/domains/sewingataga.co.uk/public_html", "/"):
        try:
            ftp.cwd(folder)
        except ftplib.error_perm:
            continue
        if remote_size(ftp, "index.html") is not None and remote_size(ftp, "panel/index.php") is not None:
            break
    else:
        sys.exit("Could not find the website's folder on the server. Nothing was uploaded.")

    made = set()
    uploaded = 0
    for rel in files:
        size = (DIST / rel).stat().st_size
        if order(rel) == 0 and remote_size(ftp, rel) == size:
            continue
        parts = rel.split("/")[:-1]
        for i in range(1, len(parts) + 1):
            folder = "/".join(parts[:i])
            if folder not in made:
                made.add(folder)
                try:
                    ftp.mkd(folder)
                except ftplib.error_perm:
                    pass  # already there
        temp = f"{rel}.uploading"
        with open(DIST / rel, "rb") as fh:
            ftp.storbinary(f"STOR {temp}", fh, blocksize=65536)
        got = remote_size(ftp, temp)
        if got != size:
            ftp.delete(temp)
            sys.exit(f"{rel}: the server got {got} of {size} bytes. The old file is still in place.")
        ftp.rename(temp, rel)
        uploaded += 1
        print("uploaded", rel, flush=True)
    ftp.quit()
    print(f"Done: {uploaded} uploaded, {len(files) - uploaded} already up to date.")


if __name__ == "__main__":
    main()
