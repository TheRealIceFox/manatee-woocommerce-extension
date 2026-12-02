# Maintainer release guide

For maintainers publishing official Manatee plugin releases. To build a ZIP for
your own installation, follow the [installation instructions](../README.md#install).

1. Update the plugin header, `MANATEE_BTC_PAYMENTS_VERSION`, `package.json` and
   the WordPress readme's `Stable tag`. Add a changelog entry and run
   `sh tools/update-pot.sh`.
2. Run the [development checks](development.md#checks). For payment-flow changes,
   test classic checkout and Blocks with real Test/Regtest payments as well.
3. Fetch the branches/tags to publish and run the secret scanner. Review historical
   screenshots and commit metadata too; text scanning does not cover image contents.
4. Build and verify the ZIP:

   ```sh
   sh tools/build-plugin-zip.sh
   python3 tools/check-plugin-package.py
   (cd build && sha256sum --check manatee-bitcoin-payments-0.4.3.zip.sha256)
   ```

   Use the release version in the checksum filename. `.distignore` controls package
   exclusions. ZIP paths, order, permissions and timestamps are normalized; exact
   reproduction also requires the same Python/zlib versions.
5. Commit the tested source and create an annotated tag, for example `v0.4.3`.
   Sign the tag if a maintainer signing key is available.
6. Push the branch and tag, check GitHub CI, then publish the release with the
   versioned ZIP and its `.zip.sha256` file. Include upgrade steps and test results.
   GitHub's automatic source archive is not the installable WordPress package.

CI uploads build artifacts but does not publish releases or push tags.

## GitHub settings

Enable secret scanning, push protection, Dependabot alerts and private vulnerability
reporting. Require passing checks on `main` and protect release tags. Workflows
use read-only repository access, pinned action commits and no production credentials.
Push branches and tags explicitly rather than mirroring private refs or stashes.
Review existing Actions logs before making a private GitHub repository public.

## Upgrading to 0.4.3

Custom webhook senders must supply timestamped signatures and an event type in
the signed body. The Manatee API dispatcher already sends both. Delivery workers
must retry HTTP 503 responses when another event holds the order lock.

The lock requires the same primary database connection as order writes; check
custom database routing before upgrading. See [webhook details](security.md#webhooks).
No order metadata or settings migration is required.

## Local validation, 2026-12-02

Prepared 0.4.3 source, before release:

- 103 unit tests / 376 assertions passed on PHP 8.2.31 and 8.3.6.
- Composer validation, PHP/JavaScript syntax, PHPCS and Actionlint passed.
  Composer and npm audits reported no known vulnerabilities.
- 65 integration checks passed per HPOS mode on WordPress 7.2 RC3 / WooCommerce
  11.3.1. Plugin Check 2.2.0 reported no errors and two performance warnings for
  payment-ID metadata lookup (`meta_key` / `meta_value`).
- 15 QR decoding tests passed across versions 1–6 and BTC/BCH/XMR.
- Gitleaks 8.30.1 reported no secrets in local history or publishable source.
  Twelve historical screenshot versions were reviewed without visible credentials
  or apparent real customer data.
- Package contents, license, checksum and repeat-build equality passed.

PHP 8.1/8.4 and hosted GitHub CI were not executed locally. WordPress 7.2 final,
real-wallet browser checkout and public testnet/mainnet payments were not tested
for this version.
