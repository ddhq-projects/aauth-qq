# AAuth QQ — QQ Connect для AAuth

Базовый плагин (обязателен): [AAuth](https://github.com/ddhq-projects/aauth).

Отдельный addon к [AAuth](https://github.com/ddhq-projects/aauth), регистрирующий только провайдера `qq` (QQ Connect
OAuth 2.0 через `HybridOAuthProvider` и тонкий `QQDriver` поверх
`\Hybridauth\Provider\QQ` из HybridAuth 3.13, поставляемого core).

Addon использует публичный контракт core:

- `AAuth\Social\CoreApi::registerSchema()` — настройки `AAUTH_QQ_*` с тем же
  каскадом `константа → env → admin → default`;
- `AAuth\Social\CoreApi::config()` — чтение настроек;
- hook `aauth/social/register_providers` — регистрация через
  `AAuth\Social\Providers\HybridOAuthProvider`;
- filter `aauth/settings/providers` — секция QQ на вкладке
  Settings → AAuth → Connections (порядок 90);
- filter `aauth/social/provider_icons` — иконка `assets/icons/qq.svg`;
- filter `aauth/settings/addons` — карточка активного addon.

## Границы загрузки

- Требует PHP 8.2+ и AAuth core 0.3.0+ с Social Login API (`CoreApi::VERSION = 1`).
- При несовместимости или отсутствии core addon безопасно прекращает
  загрузку, показывает причину администратору и не влияет на работу core.
- Runtime Composer-зависимостей нет: HybridAuth поставляет core.

## Настройки

`AAUTH_QQ_ENABLED`, `AAUTH_QQ_CLIENT_ID` (App ID),
`AAUTH_QQ_CLIENT_SECRET` (App Key), `AAUTH_QQ_SCOPE` (по умолчанию
`get_user_info`). QQ не возвращает подтверждённый email (`email=null`,
`emailVerified=false`), поэтому работают вход по существующей связи и
привязка, а новая регистрация отклоняется политикой core.

Callback URI: `/wp-json/aauth/v1/qq/callback`. Подробнее —
[`docs/providers/qq.md`](docs/providers/qq.md).

## Тесты

```bash
cd includes/aauth-qq
php ../aauth/vendor/bin/phpunit
```

Реальные приложения и credentials до production не проверены; live smoke
QQ Connect остаётся **blocked**.
