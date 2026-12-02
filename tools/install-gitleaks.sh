#!/usr/bin/env sh
# Install the pinned Linux x86_64 scanner into a caller-selected directory.
set -eu
if [ "$(uname -s):$(uname -m)" != 'Linux:x86_64' ]; then
  printf '%s\n' 'Install Gitleaks 8.30.1 for your platform: https://github.com/gitleaks/gitleaks/releases/tag/v8.30.1' >&2
  exit 1
fi
destination="${1:?Usage: sh tools/install-gitleaks.sh DESTINATION}"
mkdir -p "$destination"
work_dir="$(mktemp -d)"
trap 'rm -rf "$work_dir"' EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
curl --fail --silent --show-error --location --proto '=https' --tlsv1.2 \
  https://github.com/gitleaks/gitleaks/releases/download/v8.30.1/gitleaks_8.30.1_linux_x64.tar.gz \
  -o "$work_dir/gitleaks.tar.gz"
(cd "$work_dir" && printf '%s\n' '551f6fc83ea457d62a0d98237cbad105af8d557003051f41f3e7ca7b3f2470eb  gitleaks.tar.gz' | sha256sum --check --status)
tar -xzf "$work_dir/gitleaks.tar.gz" -C "$destination" gitleaks
