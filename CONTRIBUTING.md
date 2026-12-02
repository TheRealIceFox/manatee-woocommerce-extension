# Contributing

Describe the problem and how to reproduce it before proposing a change. Keep
unrelated refactors separate. Payment changes need regression tests for both
successful and failed requests. Use synthetic orders and credentials in fixtures.

Run the [development checks](docs/development.md#checks) before opening a pull
request. Changes to checkout, webhooks or order storage also need the Docker
integration suite; QR changes need the decoding tests. State which checks you ran
and which you could not run. Only raise compatibility labels after testing the
stated versions.

Production PHP uses WordPress-Extra and PHPCompatibilityWP. Tests use PSR-12 with
exceptions for WordPress/WooCommerce doubles. Explain non-obvious decisions in
comments; avoid repeating what the code already says.

Pull requests should describe the behavior change, tests and any upgrade steps.
Contributions use the project's GPL-2.0-or-later license.

Report vulnerabilities through [SECURITY.md](SECURITY.md).
