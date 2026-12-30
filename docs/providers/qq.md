# Provider card: QQ (`qq`)

- **Provider ID:** `qq`
- **Label:** QQ
- **Adapter:** core `AAuth\Social\Providers\HybridOAuthProvider` with
  `AAuthQq\Providers\QQDriver` extending `Hybridauth\Provider\QQ` (HybridAuth
  3.13.0 pinned by core).
- **Callback methods:** `GET`, `POST`.
- **Issuer namespace:** `qq:` + первые 16 hex `sha256(client_id)`.
- **Sources checked:** 2026-12-30 — QQ Connect OAuth2 documentation
  (`https://wiki.connect.qq.com/`) and vendor `QQ.php` in HybridAuth 3.13.0.

## Protocol (implemented by driver contract)

| Step | Request |
| --- | --- |
| Authorize | `GET https://graph.qq.com/oauth2.0/authorize` with `response_type=code`, `client_id` (App ID), `redirect_uri`, `state`, `scope` |
| Token | `GET https://graph.qq.com/oauth2.0/token` with `grant_type=authorization_code`, `client_id`, `client_secret` (App Key), `code`, `redirect_uri` (through HybridAuth) |
| OpenID | `GET https://graph.qq.com/oauth2.0/me` with `access_token` and `fmt=json`; response contains `openid` |
| Profile | `GET https://graph.qq.com/user/get_user_info` with `access_token`, `oauth_consumer_key` (App ID), `openid`, `format=json` / `fmt=json` |

- **Flow state:** `state` is stored in the core flow row (`FlowStorage` key
  `QQDriver.authorization_state`); missing or mismatched state is rejected by
  `HybridDriverTrait`. Core owns one-time flow consumption and browser binding.
- **Responses:** JSON and JSONP `callback( {...} );` are decoded; malformed
  payloads, non-2xx responses, transport errors, a missing/empty `openid`, or
  a profile `ret` other than `0`/`"0"` map to `SocialAuthException`. The token
  endpoint query-string response is parsed through HybridAuth.
- **Subject:** non-empty `openid`, kept as a string. Issuer includes the app
  client ID namespace, so the same `openid` under another QQ app is a separate
  identity.
- **Profile:** display name from `nickname`; avatar from `figureurl_qq_2` /
  `figureurl_2`, fallback `figureurl_qq_1` / `figureurl_1`; optional
  `gender` / `province` / `city` are passed through when present. Missing
  optional fields become empty values/null without error.
- **Email:** QQ Connect `get_user_info` does not return email. Profile is
  always `email=null`, `emailVerified=false`: existing link sign-in and
  account linking work; new-account registration is rejected by core policy,
  and email matching never merges accounts.
- **Default scope:** `get_user_info`; `SCOPE` is configurable and an empty
  value falls back to this default. No additional permissions are requested by
  default.
- **Settings:** `AAUTH_QQ_ENABLED` (default `false`), `AAUTH_QQ_CLIENT_ID`
  (App ID), `AAUTH_QQ_CLIENT_SECRET` (App Key, secret), `AAUTH_QQ_SCOPE`.
- **Admin:** connections order 90, label `QQ`, icon `assets/icons/qq.svg`.

Callback URI: `/wp-json/aauth/v1/qq/callback`.

## Confirmation before production / live smoke

**Live smoke status: blocked (2026-12-30).** No real QQ Connect application or
credentials (App ID/App Key) were available during implementation. Before
enabling on production confirm on the target app:

- token endpoint accepts GET with `client_secret` in query parameters and
  returns `access_token`/`expires_in` in the query-string format HybridAuth
  parses;
- `/oauth2.0/me` with `fmt=json` returns JSON or a JSONP callback the driver
  decodes, and `openid` is present and stable across sign-ins and nickname /
  avatar changes;
- `/user/get_user_info` accepts the sent `oauth_consumer_key`, `openid`,
  `format`/`fmt` and `access_token` parameters and returns `ret: 0`; confirm
  actual field names for avatar fallback on the app;
- the app allows the callback URI above (and required site domain) on
  local/target domain;
- real app has `get_user_info` scope.

Unit tests use a fake HybridAuth HTTP client and do not prove the live API
contract.
