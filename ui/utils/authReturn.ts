const LOCAL_ORIGIN = 'http://local.invalid'
const CONTROL_CHARACTERS = /[\u0000-\u001f\u007f-\u009f]/
const AUTH_PATH = /^\/(?:auth(?:\/|$)|login\/?$|register\/?$|logout\/?$)/i

export const OAUTH_RETURN_KEY = 'auth:return'

export function safeReturnPath(raw: unknown): string | null {
  if (typeof raw !== 'string' || raw.length > 2048 || raw !== raw.trim()
    || !raw.startsWith('/') || raw.startsWith('//') || raw.includes('\\')
    || CONTROL_CHARACTERS.test(raw)) return null

  try {
    const url = new URL(raw, LOCAL_ORIGIN)
    if (url.origin !== LOCAL_ORIGIN || url.pathname.startsWith('//')) return null

    const pathname = decodeURIComponent(url.pathname)
    if (CONTROL_CHARACTERS.test(pathname) || pathname.includes('\\')
      || pathname.startsWith('//') || AUTH_PATH.test(pathname)) return null

    return url.pathname + url.search + url.hash
  } catch {
    return null
  }
}

export function authLink(returnTo: unknown, tab?: 'login' | 'register') {
  const query: { tab?: 'login' | 'register'; return?: string } = {}
  if (tab) query.tab = tab
  const path = safeReturnPath(returnTo)
  if (path) query.return = path
  return { path: '/auth', query }
}

export function saveOAuthReturn(raw: unknown): void {
  try {
    const path = safeReturnPath(raw)
    if (path) sessionStorage.setItem(OAUTH_RETURN_KEY, path)
    else sessionStorage.removeItem(OAUTH_RETURN_KEY)
  } catch {
    // Storage can be unavailable during SSR or blocked by the browser.
  }
}

export function takeOAuthReturn(): string | null {
  try {
    const raw = sessionStorage.getItem(OAUTH_RETURN_KEY)
    sessionStorage.removeItem(OAUTH_RETURN_KEY)
    return safeReturnPath(raw)
  } catch {
    return null
  }
}
