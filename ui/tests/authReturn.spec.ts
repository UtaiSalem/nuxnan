import { afterEach, describe, expect, it, vi } from 'vitest'
import { authLink, OAUTH_RETURN_KEY, safeReturnPath, saveOAuthReturn, takeOAuthReturn } from '~/utils/authReturn'

afterEach(() => vi.unstubAllGlobals())

describe('safeReturnPath', () => {
  it.each([
    undefined, null, 42, {}, ['/courses'], '', 'courses',
    'https://evil', '//evil', '/\\evil', '/courses\\evil', 'javascript:alert(1)',
    '/%09/evil', '/\t/evil', '/a\n/b', '/a\r/b', '/a\0/b', '/a\u007f/b',
    ' /courses', '/courses ', '/courses\n', '/%5cevil', '/%2f/evil',
    '/x/..//evil', '/%', '/%E0%A4%A', '/' + 'a'.repeat(2048),
    '/auth', '/AUTH', '/auth/login', '/Auth/callback?x=1',
    '/login', '/REGISTER', '/logout', '/login/',
    '/x/../auth', '/x/%2e%2e/auth', '/%61uth/callback',
  ])('rejects unsafe input %j', (raw) => {
    expect(safeReturnPath(raw)).toBeNull()
  })

  it.each(['/', '/courses/123?tab=support#donate', '/author', '/login-help', '/' + 'a'.repeat(2047)])('accepts %s', (path) => {
    expect(safeReturnPath(path)).toBe(path)
  })

  it('preserves Thai paths, queries and fragments using URL serialization', () => {
    const path = '/โรงเรียน/ไทย?ชื่อ=ภาษาไทย#สนับสนุน'
    const url = new URL(path, 'http://local.invalid')
    expect(safeReturnPath(path)).toBe(url.pathname + url.search + url.hash)
  })

  it('normalizes dot segments', () => {
    expect(safeReturnPath('/courses/../schools?a=1#support')).toBe('/schools?a=1#support')
  })
})

describe('authLink', () => {
  it('includes a safe return and optional tab', () => {
    expect(authLink('/invite/code?x=1#join', 'login')).toEqual({ path: '/auth', query: { tab: 'login', return: '/invite/code?x=1#join' } })
    expect(authLink('/courses')).toEqual({ path: '/auth', query: { return: '/courses' } })
  })

  it('omits unsafe and absent return values', () => {
    expect(authLink('//evil', 'register')).toEqual({ path: '/auth', query: { tab: 'register' } })
    expect(authLink(undefined)).toEqual({ path: '/auth', query: {} })
  })
})

describe('OAuth return storage', () => {
  function mockStorage() {
    const entries = new Map<string, string>()
    const storage = {
      getItem: vi.fn((key: string) => entries.get(key) ?? null),
      setItem: vi.fn((key: string, value: string) => { entries.set(key, value) }),
      removeItem: vi.fn((key: string) => { entries.delete(key) }),
    }
    vi.stubGlobal('sessionStorage', storage)
    return storage
  }

  it('saves and consumes a safe path exactly once', () => {
    const storage = mockStorage()
    saveOAuthReturn('/schools/demo?x=1#support')
    expect(storage.setItem).toHaveBeenCalledWith(OAUTH_RETURN_KEY, '/schools/demo?x=1#support')
    expect(takeOAuthReturn()).toBe('/schools/demo?x=1#support')
    expect(takeOAuthReturn()).toBeNull()
  })

  it.each([undefined, '//evil', ['/courses']])('clears stale return for %j', (raw) => {
    mockStorage()
    saveOAuthReturn('/courses')
    saveOAuthReturn(raw)
    expect(takeOAuthReturn()).toBeNull()
  })

  it('removes and rejects a tampered stored path', () => {
    const storage = mockStorage()
    storage.setItem(OAUTH_RETURN_KEY, '//evil')
    expect(takeOAuthReturn()).toBeNull()
    expect(storage.removeItem).toHaveBeenCalledWith(OAUTH_RETURN_KEY)
    expect(storage.getItem(OAUTH_RETURN_KEY)).toBeNull()
  })

  it('works without browser storage during SSR', () => {
    vi.stubGlobal('sessionStorage', undefined)
    expect(() => saveOAuthReturn('/courses')).not.toThrow()
    expect(takeOAuthReturn()).toBeNull()
  })

  it.each(['getItem', 'setItem', 'removeItem'] as const)('handles storage %s failures', (method) => {
    const storage = mockStorage()
    storage[method].mockImplementation(() => { throw new Error('Storage blocked') })
    expect(() => saveOAuthReturn('/courses')).not.toThrow()
    expect(() => saveOAuthReturn(undefined)).not.toThrow()
    expect(takeOAuthReturn()).toBeNull()
  })
})
