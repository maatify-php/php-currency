# Security Policy

[![Maatify PHP Currency](https://img.shields.io/badge/Maatify-PHP_Currency-blue?style=for-the-badge)](https://github.com/maatify-php/php-currency)
[![Maatify Ecosystem](https://img.shields.io/badge/Maatify-Ecosystem-9C27B0?style=for-the-badge)](https://github.com/Maatify-ltd)

## Supported versions

No release has been published through an external Composer distribution yet. There is no supported Stable release line and no supported Release Candidate line. The default branch contains the current in-development implementation.

## Release artifact identity

- Release Target: `1.0.0-rc.1`
- Artifact lifecycle: Release Candidate (prepared)
- Publication State at qualification: unpublished
- Stable Support: none

This identity describes a prepared Release Candidate and does not establish a supported Release Candidate or Stable line. Publication requires separate Owner Release Authorization and actual external availability.

## Reporting a vulnerability

Report suspected vulnerabilities privately to [support@maatify.dev](mailto:support@maatify.dev). Keep vulnerability details out of public issues and pull requests. Include the affected commit, the affected capability, and enough information to reproduce the behavior with synthetic data. Remove credentials and private data before sending a report. Coordinate disclosure with the maintainers.

## Scope

This policy covers the Package code and schema in this repository (`src/`, `schema/currency.sql`, and package-owned public contracts). The Host owns database credentials, access control, request limits, language availability, and presentation/reporting layers. Report issues specific to a dependency through that dependency's security policy.
