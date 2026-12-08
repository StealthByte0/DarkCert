# Security policy

## Reporting a vulnerability

Please **do not open a public issue**. Use GitHub's private reporting:
**Security → Report a vulnerability** in this repository. You will get an answer as soon as possible.

## Supported versions

Only the latest version on `main` (and the `ghcr.io/stealthbyte0/darkcert:latest` image) receives fixes.

## How DarkCert stays up to date

- The Docker image is rebuilt **every week** from the newest `php:8.4-apache-trixie` base with
  `apt-get upgrade`, scanned with Trivy and published only if no fixable CRITICAL issue is found.
- Dependabot opens a pull request when the base image or a GitHub Action has a new version.
- Results of the scans are in **Security → Code scanning**.

To update a running installation: `docker compose pull && docker compose up -d`.
