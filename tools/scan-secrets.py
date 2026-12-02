#!/usr/bin/env python3
"""Scan local Git history and publishable source, without exposing ignored .env files."""
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
SCANNER = os.environ.get("GITLEAKS", "gitleaks")
COMMON = ["--redact=100", "--no-banner"]
subprocess.run(
    [SCANNER, "git", str(ROOT), "--log-opts=--all --full-history -m", *COMMON], check=True
)
paths = subprocess.check_output(
    ["git", "ls-files", "--cached", "--others", "--exclude-standard", "-z"], cwd=ROOT
).split(b"\0")
with tempfile.TemporaryDirectory(prefix="manatee-source-scan-") as temporary:
    destination = Path(temporary)
    for raw_path in paths:
        if not raw_path:
            continue
        relative = Path(os.fsdecode(raw_path))
        source = ROOT / relative
        # A tracked file can have been deleted in the working tree.
        if not source.exists():
            continue
        if source.is_symlink():
            raise SystemExit(f"Review symbolic link before publication: {relative}")
        target = destination / relative
        target.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(source, target)
    subprocess.run([SCANNER, "dir", temporary, *COMMON], check=True)
