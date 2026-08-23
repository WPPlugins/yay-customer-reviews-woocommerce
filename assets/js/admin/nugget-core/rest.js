/** Nugget REST helpers: URL joining + fetch wrapper with nonce + WP_Error handling. */

/** Join a WP REST base URL (pretty or ?rest_route=) with a path safely */
export function joinRestUrl(base, path) {
  if (base.indexOf('?') !== -1 && path.indexOf('?') !== -1) {
    return base + path.replace('?', '&');
  }
  return base + path;
}

/** fetch() wrapper: nonce header + JSON parse + WP_Error-aware rejection */
export function restRequest(config, path, options) {
  options = options || {};
  options.headers = Object.assign(
    { 'X-WP-Nonce': config.nonce, 'Content-Type': 'application/json' },
    options.headers || {}
  );
  return window.fetch(joinRestUrl(config.restUrl, path), options).then(function (res) {
    return res.json().then(function (data) {
      if (!res.ok) {
        throw new Error((data && data.message) || 'Request failed');
      }
      return data;
    });
  });
}
