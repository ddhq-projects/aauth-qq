# AGENTS: `aauth-qq`

Отдельный addon к [AAuth](https://github.com/ddhq-projects/aauth): только QQ Connect. Общие пользователи, связи,
flow, сессии, настройки, аудит и HTTP-транспорт остаются в core.

- Не создавать здесь JWT, cookie-сессии, таблицы пользователей, отдельный
  callback namespace и второй экземпляр HybridAuth.
- Провайдер использует core `HybridOAuthProvider` и `HybridDriverTrait`; свой
  драйвер — тонкая адаптация `\Hybridauth\Provider\QQ` без патча vendor.
- Endpoints только `https://graph.qq.com/oauth2.0/*` и
  `https://graph.qq.com/user/get_user_info`; token запрос через HybridAuth.
- Scope по умолчанию `get_user_info`, лишние права не запрашивать. Subject —
  непустой строковый `openid`; `ret` принимается только `0`/`"0"`; JSONP и
  JSON `callback(...)` поддерживаются; avatar — `figureurl_qq_2` /
  `figureurl_2` с fallback на `figureurl_qq_1` / `figureurl_1`.
- Email QQ Connect не возвращает: профиль всегда `email=null`,
  `emailVerified=false`; не объявлять почту подтверждённой и не включать
  авторегистрацию.
- Настройки объявлять в `Plugin::definitions()` и регистрировать через
  `CoreApi::registerSchema()`; поля — через `aauth/settings/providers`;
  карточку — через `aauth/settings/addons`.
- Провайдера регистрировать только в `aauth/social/register_providers`;
  иконку хранить в `assets/icons/qq.svg` и отдавать через
  `aauth/social/provider_icons`.
- Перед изменением протокола обновить `docs/providers/qq.md`.
- Тесты: `php ../aauth/vendor/bin/phpunit` из этого каталога.
