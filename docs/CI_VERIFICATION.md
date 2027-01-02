# التحقق المحلي وCI — `maatify/currency`

هذا الملف يوثّق العقد المحلي المكافئ لبوابات CI وفق `CI_WORKFLOW_STANDARD.md` (§2.1، §18)، بحيث كل بوابة إلزامية لها أمر محلي بنفس دلالة التحقق.

## النسخ المثبّتة
| الأداة | الإصدار المثبّت | البصمة |
| --- | --- | --- |
| PHP | `^8.4` (مصفوفة CI: `8.4`، `8.5`، `8.6`؛ `platform.php` للتطوير = `8.4.0`) | — |
| Composer | `2.11.3` (نموذج dependency-policy في 2.10+) | `04f8b003da4e3a2459056591fbfebd02b4dc3e5adeb158616b90cf55a65113ec` |
| `actionlint` | `1.7.7` | `023070a287cd8cccd71515fedc843f1985bf96c436b7effaecce67290e7e0757` |
| `php-cs-fixer` | `^3.95` (config `.php-cs-fixer.php`، preset `@PER-CS3x0`) | — |
| `actions/checkout` | `v5.0.0` | `08c6903cd8c0fde910a37f88322edcfb5dd907a8` |
| `shivammathur/setup-php` | `2.41.0` | `c91f2a269170e088f7ac26baf75b2ed61772ce8a` |

لا يوجد `composer.lock` متتبّع (سياسة المكتبات القابلة لإعادة الاستخدام)؛ CI يولّد lock مؤقتًا عبر `composer update` ولا يرفعه.

## التشغيل المحلي الكامل (مطابق لكل بوابات CI)
```bash
curl -fsSL https://getcomposer.org/download/2.11.3/composer.phar -o /tmp/composer.phar
shasum -a 256 /tmp/composer.phar   # يجب أن يطابق البصمة أعلاه
COMPOSER_PHAR=/tmp/composer.phar bash scripts/verify-local.sh
```
`scripts/verify-local.sh` يشغّل بالترتيب:
1. `php scripts/check-interpreter.php ... --require-stable` — تحقق فعلي من إصدار PHP المثبّت (§7.1)
2. `php scripts/check-php-constraint.php` — فحص تقني غير منفّذ لحدود `require.php` باستخدام Composer Semver (§7.1)
3. `composer validate --strict` (§5)
4. إزالة `platform.php` مؤقتًا ثم `composer update --no-interaction --prefer-dist --no-progress` على المنصة الفعلية، ثم استعادة `composer.json` (§5، §6، §23.3)
5. `composer check-platform-reqs` بلا أي تجاوز للمنصة (§5، §7.1)
6. `php -l` على كل ملفات PHP تحت `src/` و`tests/` و`scripts/` و`examples/` (§8)
7. `vendor/bin/phpstan analyse --no-progress` — level max على `src/` و`tests/` و`examples/`، بلا baseline ولا suppressions (§8، §21)
8. `vendor/bin/php-cs-fixer fix --dry-run --diff` — فحص code style غير مُعدِّل وفق `.php-cs-fixer.php` (`@PER-CS3x0`) (§8)
9. `vendor/bin/phpunit --testsuite unit --display-all-issues --fail-on-all-issues` (§8) — يشمل اختبار عقد ملف السكيما `tests/Unit/Schema/SchemaFileContractTest.php`؛ على platform 8.4.0 يحل `phpunit/phpunit` 12.5.x وعلى المنصة الفعلية يحل 13.5.7
10. `bash scripts/with-integration-db.sh bash scripts/verify-examples.sh` — تشغيل كل الأمثلة على MySQL مؤقت معزول عبر `compose.integration.yaml` مع تطبيق `schema/currency.sql` وتفكيك كامل للموارد؛ يتطلب Docker (§8، §10.2)
11. `bash scripts/with-integration-db.sh bash scripts/integration-suite.sh` — Integration suite كاملة على MySQL حقيقي مع تكرار التشغيل مرتين لإثبات Repeatability وعدم وجود residue، وتفكيك كامل؛ يتطلب Docker (§11)
12. `bash scripts/verify-consumer.sh` — Consumer Verification Harness خارجي: ينشئ Composer consumer root نظيفًا خارج جذر المكتبة، يحل ويثبّت `maatify/currency` كـdependency عبر Composer، يثبت production PSR-4 autoload، يطبّق `schema/currency.sql` من الـartifact المثبت، ويشغّل workflow عامًا عبر الـpublic API؛ يُنفّذ مرتين كل مرة على MySQL مؤقت جديد وتفكيك كامل؛ يتطلب Docker و`COMPOSER_PHAR` (§2.2، Testing §3.4)
13. `bash scripts/check-whitespace.sh` — `git diff --check` + فحص المسافات الزائدة وعلامات الدمج في كل الملفات المتتبّعة (§8)
14. `composer audit --no-interaction --abandoned=fail` مع حظر متغيرات تخفيف السياسة (§5.1، §9)
15. `bash scripts/verify-governance.sh` — `actionlint` + helper الحوكمة

## بوابات GitHub Actions
- `.github/workflows/governance.yml` → **`Governance Gate`** (ثابت الاسم، يفحص `needs.verify.result`)
- `.github/workflows/ci.yml` → **`CI Gate`** (ثابت الاسم، يفحص `php-compatibility` و`lowest-dependencies` و`integration` و`consumer-verification` و`audit`)
- حماية `main` تتطلب هذين الـgate فقط، بلا إلزام مراجعة بشرية، مع `enforce_admins: true` و`strict: true`.

### مصفوفة التوافق
| المرحلة | PHP | رسوم التبعيات | الفحوص |
| --- | --- | --- | --- |
| `php-compatibility` | `8.4`، `8.5`، `8.6` | أحدث توافق على المنصة الفعلية (مع إزالة `platform.php` مؤقتًا) | interpreter + validate + boundary + platform + lint + PHPStan + code style dry-run (8.4 فقط) + PHPUnit + مثال smoke على MySQL (8.4 فقط) + whitespace |
| `lowest-dependencies` | `8.4` | `--prefer-lowest --prefer-stable` مع `platform.php: 8.4.0` | interpreter + validate + boundary + platform + PHPStan + PHPUnit + `scripts/with-integration-db.sh` + `scripts/integration-suite.sh` |
| `integration` | `8.4`، `8.6` | PHP 8.4/8.6 مع مصفوفة MySQL: `8.0.16`، `8.4` (عبر `CURRENCY_INTEGRATION_DB_IMAGE`) | interpreter + validate + boundary + platform + `scripts/with-integration-db.sh` + `scripts/integration-suite.sh` (تشغيل مزدوج للـRepeatability) |
| `consumer-verification` | `8.4` | PHP 8.4 مع Composer consumer root نظيف خارج جذر المكتبة | interpreter + validate + boundary + `scripts/verify-consumer.sh` (تثبيت الـartifact كـdependency، production autoload، schema المثبتة، وتشغيل workflow عام مرتين على MySQL مؤقت جديد) |
| `audit` | `8.6` | أحدث توافق (مع إزالة `platform.php` مؤقتًا) | interpreter + dependency-policy audit + `actionlint` |

بنية Integration موحدة: `compose.integration.yaml` + `scripts/with-integration-db.sh` (MySQL مؤقت معزول، credentials مؤقتة، منفذ loopback ديناميكي، healthcheck، تطبيق `schema/currency.sql`، وتفكيك كامل عند النجاح والفشل) وتُستخدم للأمثلة (`verify-examples.sh`) واختبارات Integration (`integration-suite.sh` بتشغيل مزدوج) والـConsumer Verification Harness (`verify-consumer.sh` بتشغيلين من consumer states نظيفة). المتغيرات المتاحة للاختبارات: `CURRENCY_INTEGRATION_DB_DSN`، `CURRENCY_INTEGRATION_DB_USER`، `CURRENCY_INTEGRATION_DB_PASSWORD`.

Consumer Verification Harness (`scripts/verify-consumer.sh` + `scripts/cvh/run-consumer.sh` + `tests/Consumer/consumer-workflow.php`) دليل خارجي مستقل وفق `TESTING_STANDARD §3.4`: يشغّل الـworkflow عبر Composer consumer root منفصل مثبت فيه `maatify/currency` كـdependency مع production autoload فقط، ويستخدم `schema/currency.sql` من الـartifact المثبت، ولا يعتمد على `autoload-dev` أو test namespace أو بيئة المكتبة، ويُشغّل مرتين من حالة نظيفة.
