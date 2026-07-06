#!/usr/bin/env sh
set -eu

ROOT_DIR="$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)"
PLUGIN_DIR="$ROOT_DIR/manatee-bitcoin-payments"
BUILD_DIR="$ROOT_DIR/build"
ZIP_NAME="manatee-bitcoin-payments.zip"
STAGING_DIR="$BUILD_DIR/manatee-bitcoin-payments"

rm -rf "$STAGING_DIR" "$BUILD_DIR/$ZIP_NAME"
mkdir -p "$STAGING_DIR"

(
	cd "$PLUGIN_DIR"
	tar \
		--exclude-from=".distignore" \
		-cf - .
) | (
	cd "$STAGING_DIR"
	tar -xf -
)

(
	cd "$BUILD_DIR"
	if command -v zip >/dev/null 2>&1; then
		zip -qr "$ZIP_NAME" "manatee-bitcoin-payments"
	elif php -r 'exit(class_exists("ZipArchive") ? 0 : 1);'; then
		ZIP_PATH="$BUILD_DIR/$ZIP_NAME" STAGING_DIR="$STAGING_DIR" ZIP_PREFIX="manatee-bitcoin-payments" php <<'PHP'
<?php
$zipPath = getenv('ZIP_PATH');
$stagingDir = getenv('STAGING_DIR');
$prefix = getenv('ZIP_PREFIX');

$zip = new ZipArchive();
if (true !== $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE)) {
	fwrite(STDERR, "Could not create ZIP archive.\n");
	exit(1);
}

$iterator = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator($stagingDir, FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::SELF_FIRST
);

foreach ($iterator as $file) {
	$path = $file->getPathname();
	$relative = $prefix . '/' . substr($path, strlen($stagingDir) + 1);
	if ($file->isDir()) {
		$zip->addEmptyDir($relative);
	} else {
		$zip->addFile($path, $relative);
	}
}

$zip->close();
PHP
	else
		printf '%s\n' 'Install zip or enable PHP ZipArchive to build the plugin ZIP.' >&2
		exit 1
	fi
)

printf '%s\n' "$BUILD_DIR/$ZIP_NAME"
