#!/usr/bin/env python3
"""Build deterministic WordPress ZIPs using the plugin's .distignore."""
from datetime import datetime, timezone
import fnmatch
import hashlib
import json
from pathlib import Path
import re
import shutil
import zipfile

ROOT = Path(__file__).resolve().parents[1]
PLUGIN = ROOT / "manatee-bitcoin-payments"
BUILD = ROOT / "build"
source = (PLUGIN / "manatee-bitcoin-payments.php").read_text()
version = re.search(r"^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+)$", source, re.M).group(1)
assert f"define( 'MANATEE_BTC_PAYMENTS_VERSION', '{version}' );" in source
assert json.loads((PLUGIN / "package.json").read_text())["version"] == version
assert f"Stable tag: {version}\n" in (PLUGIN / "readme.txt").read_text()
patterns = [line.strip() for line in (PLUGIN / ".distignore").read_text().splitlines()
            if line.strip() and not line.startswith("#")]
BUILD.mkdir(exist_ok=True)
archive = BUILD / f"{PLUGIN.name}-{version}.zip"
# A fixed ZIP timestamp makes the package independent of checkout mtimes and timezones.
stamp = datetime(1980, 1, 1, tzinfo=timezone.utc).timetuple()[:6]
with zipfile.ZipFile(archive, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as package:
    for path in sorted(PLUGIN.rglob("*")):
        relative = path.relative_to(PLUGIN).as_posix()
        if any(fnmatch.fnmatch(relative, pattern) or relative.startswith(pattern.rstrip("/") + "/")
               for pattern in patterns):
            continue
        if path.is_symlink():
            raise SystemExit(f"Refusing symbolic link in plugin package: {relative}")
        if not path.is_file():
            continue
        entry = zipfile.ZipInfo(f"{PLUGIN.name}/{relative}", stamp)
        entry.compress_type = zipfile.ZIP_DEFLATED
        entry.create_system = 3
        entry.external_attr = 0o100644 << 16
        package.writestr(entry, path.read_bytes(), compresslevel=9)
shutil.copyfile(archive, BUILD / f"{PLUGIN.name}.zip")
digest = hashlib.sha256(archive.read_bytes()).hexdigest()
checksum = archive.with_suffix(".zip.sha256")
checksum.write_text(f"{digest}  {archive.name}\n")
print(archive)
print(checksum)
