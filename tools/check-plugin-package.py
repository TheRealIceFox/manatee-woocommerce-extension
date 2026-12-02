#!/usr/bin/env python3
"""Verify installable package contents and the versioned artifact checksum."""
import hashlib
from pathlib import Path, PurePosixPath
import re
import zipfile

ROOT = Path(__file__).resolve().parents[1]
source = (ROOT / "manatee-bitcoin-payments/manatee-bitcoin-payments.php").read_text()
version = re.search(r"^ \* Version: ([0-9.]+)$", source, re.M).group(1)
archive = ROOT / "build" / f"manatee-bitcoin-payments-{version}.zip"
expected = archive.with_suffix(".zip.sha256").read_text().split()[0]
assert hashlib.sha256(archive.read_bytes()).hexdigest() == expected, "Checksum mismatch"
assert archive.read_bytes() == (ROOT / "build/manatee-bitcoin-payments.zip").read_bytes()
with zipfile.ZipFile(archive) as package:
    names = set(package.namelist())
    prefix = "manatee-bitcoin-payments/"
    for name in names:
        path = PurePosixPath(name)
        assert name.startswith(prefix) and ".." not in path.parts, name
        assert not any(part.startswith(".") for part in path.parts), name
        assert not set(path.parts) & {"tests", "vendor", "node_modules"}, name
        assert not name.endswith((".log", ".dist", ".json", ".lock")), name
    for required in ("LICENSE", "readme.txt", "manatee-bitcoin-payments.php",
                     "includes/class-manatee-webhook-lock.php"):
        assert prefix + required in names, f"Missing {required}"
    assert f"Stable tag: {version}" in package.read(prefix + "readme.txt").decode()
print(f"Package {version}: {len(names)} files, license, exclusions and checksum verified.")
