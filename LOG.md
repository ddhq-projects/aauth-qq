# LOG: `aauth-qq`

- **2026-12-30** — Initial addon: `qq` provider through core
  `HybridOAuthProvider` and `QQDriver` over vendor `\Hybridauth\Provider\QQ`,
  QQ Connect OAuth2 endpoints `graph.qq.com`, JSONP-tolerant API decoding,
  strict `openid`/`ret == 0`, avatar fallbacks, always-unverified absent email,
  schema/admin section (order 90), icon, docs and unit tests. Live smoke:
  blocked (no QQ Connect app/credentials).
