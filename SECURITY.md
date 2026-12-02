# Security policy

Report vulnerabilities to **security@manatee-api.io**, not in public issues.
Include reproduction steps, the plugin/WordPress/WooCommerce/PHP versions and
the expected impact. Remove credentials and customer data from examples.
Please coordinate disclosure with us while we investigate and prepare a fix.

Security fixes target the latest stable release; older releases do not receive
separate backports. Development code on `main` is not a published release.

[Security details](docs/security.md) describe the plugin's data flows, credential
storage and webhook handling. They cover the WooCommerce integration; the hosted
Manatee service is outside this repository.
