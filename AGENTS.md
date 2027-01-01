# AGENTS.md — maatify/currency

هذا المستودع مكتبة Composer مستقلة (`maatify/currency`) تعتمد **Selective Pinned Adoption** من المصدر المركزي `Maatify-ltd/php-engineering-standards`.

## سلطة المعايير والسياق

- **سجل الاعتماد المكتمل:** [`docs/php-engineering-standards/STANDARDS_MANIFEST.md`](docs/php-engineering-standards/STANDARDS_MANIFEST.md).
- **عقد الاعتماد:** [`docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md`](docs/php-engineering-standards/standards/STANDARDS_ADOPTION_STANDARD_AR.md).
- **فهرس القرارات الدائمة:** [`docs/decisions/DECISIONS_INDEX.md`](docs/decisions/DECISIONS_INDEX.md).
- المعايير الهندسية المنطبقة و`Pinned Operational Assets Set` مسجلة في الـManifest وحدها. لا تُجلب معايير أو Skills من `main` أو أي مرجع متحرك، ولا تُنسخ Profiles أو Standards غير منطبقة.

## مسار العمل

- **مهمة هندسية عادية:** Adoption §10.1 وAI Collaboration §7.1 — حدّد affected paths وحقائق الـartifact، طابقها مع Profile Activations المسجلة، واقرأ الأقسام المنطبقة بمعناها الكامل من الملفات المثبتة محليًا. لا إعادة Stage 1/2 ولا اتصال بـupstream.
- **Adoption / Upgrade / Manifest Validation:** Adoption §10.2 ثم §7 ثم §16.6 مقابل `Adoption Commit` المسجل، ولا يُكتب Manifest إلا عند `Overall Resolution Status = VALID`.
- **الأصول التشغيلية المثبتة:** SkillsCanonical تحت `.agents/skills/<name>/SKILL.md`، وadapters Claude Code تحت `.claude/skills/<name>/SKILL.md`، والـhelper الحتمي تحت `.agents/helpers/maatify-governance-context.php`؛ تُستخدم مساراتها المسجلة في الـManifest عند الحاجة العملية فقط.

## قواعد خاصة بالمشروع

لا استثناءات أو overrides معتمدة حاليًا. لغة التواصل والتنفيذ مع مالك المشروع هي العربية افتراضيًا وفق AI Collaboration §2.1.

## المراجع والتبعيات

- `docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md#7.1`
- `docs/php-engineering-standards/standards/ai/AI_COLLABORATION_WORKFLOW_AR.md#5.8.1`
- `docs/php-engineering-standards/standards/governance/DECISION_GOVERNANCE_STANDARD_AR.md#7`
