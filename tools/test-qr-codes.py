#!/usr/bin/env python3
"""Decode the actual PHP-generated SVGs with the independent ZXing implementation."""
from io import BytesIO
from pathlib import Path
import subprocess
from urllib.parse import unquote

import cairosvg
from PIL import Image
import zxingcpp

ROOT = Path(__file__).resolve().parents[1]
# Exercise every supported QR version and the maximum supported byte payload.
payloads = ["x" * size for size in (1, 17, 18, 32, 33, 53, 54, 78, 79, 106, 107, 134)]
payloads += [
    "bitcoin:tb1qexampleaddress?amount=0.00010000",
    "bitcoincash:q" + "a" * 41 + "?amount=0.12345678",
    "monero:" + "A" * 95 + "?tx_amount=18446744.073709551615",
]
php = r"""
define('ABSPATH', __DIR__);
require 'manatee-bitcoin-payments/includes/class-manatee-qr-code.php';
echo Manatee_QR_Code::svg_data_uri($argv[1]);
"""
for payload in payloads:
    uri = subprocess.check_output(["php", "-r", php, payload], cwd=ROOT, text=True)
    prefix = "data:image/svg+xml;charset=UTF-8,"
    if not uri.startswith(prefix):
        raise SystemExit(f"No QR code generated for {len(payload)} bytes")
    svg = unquote(uri[len(prefix):])
    # Render the exported SVG, including its quiet zone, rather than a test-only matrix.
    png = cairosvg.svg2png(bytestring=svg.encode(), output_width=600, output_height=600)
    results = zxingcpp.read_barcodes(Image.open(BytesIO(png)))
    if len(results) != 1 or results[0].text != payload:
        raise SystemExit(f"QR round trip failed for {len(payload)} bytes")
print(f"{len(payloads)} QR round trips passed (versions 1–6, BTC/BCH/XMR).")
