# AGENTS.md — maatify/php-currency

This repository is a standalone Composer library (`maatify/php-currency`) using
**Selective Pinned Adoption** from the central source
`maatify-php/php-engineering-standards`.

## Standards and context authority

- **Completed adoption record:** [`docs/php-engineering-standards/STANDARDS_MANIFEST.md`](docs/php-engineering-standards/STANDARDS_MANIFEST.md).
- **Adoption contract:** [`docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md`](docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md).
- **Durable decision index:** [`docs/decisions/DECISIONS_INDEX.md`](docs/decisions/DECISIONS_INDEX.md).
- The applicable engineering Standards and the `Pinned Operational Assets Set`
  are recorded only in the Manifest. Standards or Skills MUST NOT be fetched
  from `main` or any moving reference, and non-applicable Profiles or Standards
  MUST NOT be copied.

## Work path

- **Normal engineering task:** Adoption §10.1 and AI Collaboration §7.1 —
  identify affected paths and artifact facts, match them against the registered
  Profile Activations, and read the applicable sections in full from the
  locally pinned files. Do not repeat Stage 1/2 and do not connect to upstream.
- **Adoption / Upgrade / Manifest Validation:** Adoption §10.2, then §7, then
  §16.6 against the recorded `Adoption Commit`; the Manifest MUST NOT be
  written unless `Overall Resolution Status = VALID`.
- **Pinned operational assets:** SkillsCanonical live under
  `.agents/skills/<name>/SKILL.md`, Claude Code adapters under
  `.claude/skills/<name>/SKILL.md`, and the deterministic helper under
  `.agents/helpers/maatify-governance-context.php`; use their registered paths
  from the Manifest only when needed for the current operation.

## Project-specific rules

No exceptions or overrides are currently approved. Communication and execution
language with the project owner is Arabic by default under AI Collaboration
§2.1.

## References and dependencies

- `docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md#7.1`
- `docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md#5.8.1`
- `docs/php-engineering-standards/standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md#7`
