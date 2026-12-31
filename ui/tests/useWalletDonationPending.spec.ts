import { describe, it, expect, beforeEach, afterEach, vi } from 'vitest'
import {
  clearPending,
  legacyPendingStorageKey,
  pendingStorageKey,
  readPending,
  savePending,
  useWalletDonationPending,
  type PendingStorage,
  type PendingWalletDonation,
  type WalletDonationTarget,
} from '../composables/useWalletDonationPending'

function memoryStorage(): PendingStorage & { data: Map<string, string> } {
  const data = new Map<string, string>()
  return {
    data,
    getItem: (k: string) => (data.has(k) ? data.get(k)! : null),
    setItem: (k: string, v: string) => { data.set(k, v) },
    removeItem: (k: string) => { data.delete(k) },
  }
}

const entry: PendingWalletDonation = {
  key: 'idem-123',
  payload: { amount: '100.00', purpose: 'ค่าอุปกรณ์', anonymous: false, donor_display_name: 'สมชาย' },
}

const course5: WalletDonationTarget = { scope: 'course', targetId: 5, userId: 42 }
const academy5: WalletDonationTarget = { scope: 'academy', targetId: 5, userId: 42 }

describe('useWalletDonationPending', () => {
  let store: ReturnType<typeof memoryStorage>

  beforeEach(() => {
    store = memoryStorage()
  })

  it('puts the scope in the storage key', () => {
    expect(pendingStorageKey(course5)).toBe('wallet-donation:42:course:5')
    expect(pendingStorageKey(academy5)).toBe('wallet-donation:42:academy:5')
  })

  it('keeps course and academy with the same id apart', () => {
    savePending(course5, entry, store)
    expect(readPending(academy5, store)).toBeNull()
    expect(readPending(course5, store)).toEqual(entry)
  })

  it('saves scope/targetId next to the entry but never inside the request payload', () => {
    savePending(academy5, entry, store)
    const stored = JSON.parse(store.data.get('wallet-donation:42:academy:5')!)
    expect(stored.scope).toBe('academy')
    expect(stored.targetId).toBe(5)
    expect(stored.payload).toEqual(entry.payload)
    expect(readPending(academy5, store)).toEqual(entry)
  })

  it('resolves the legacy key for course only', () => {
    expect(legacyPendingStorageKey(course5)).toBe('wallet-donation:42:5')
    expect(legacyPendingStorageKey(academy5)).toBeNull()
  })

  it('reads a legacy entry for course and ignores it for academy', () => {
    store.setItem('wallet-donation:42:5', JSON.stringify(entry))
    expect(readPending(academy5, store)).toBeNull()
    // academy read must not touch the course's legacy entry
    expect(store.data.has('wallet-donation:42:5')).toBe(true)
    expect(readPending(course5, store)).toEqual(entry)
  })

  it('migrates a legacy entry to the scoped key and removes the old one', () => {
    store.setItem('wallet-donation:42:5', JSON.stringify(entry))
    expect(readPending(course5, store)).toEqual(entry)
    expect(store.data.has('wallet-donation:42:5')).toBe(false)
    const migrated = JSON.parse(store.data.get('wallet-donation:42:course:5')!)
    expect(migrated).toMatchObject({ key: entry.key, payload: entry.payload, scope: 'course', targetId: 5 })
    // second read comes from the new key
    expect(readPending(course5, store)).toEqual(entry)
  })

  it('prefers the scoped key over the legacy key', () => {
    const newer = { ...entry, key: 'idem-new' }
    savePending(course5, newer, store)
    store.setItem('wallet-donation:42:5', JSON.stringify(entry))
    expect(readPending(course5, store)).toEqual(newer)
  })

  it('clear removes both the scoped and the legacy key for course', () => {
    savePending(course5, entry, store)
    store.setItem('wallet-donation:42:5', JSON.stringify(entry))
    clearPending(course5, store)
    expect(store.data.size).toBe(0)
  })

  it('clear for academy leaves a course legacy entry with the same id alone', () => {
    savePending(academy5, entry, store)
    store.setItem('wallet-donation:42:5', JSON.stringify(entry))
    clearPending(academy5, store)
    expect(store.data.has('wallet-donation:42:academy:5')).toBe(false)
    expect(store.data.has('wallet-donation:42:5')).toBe(true)
  })

  it('ignores an entry whose stored scope/targetId does not match', () => {
    store.setItem('wallet-donation:42:academy:5', JSON.stringify({ ...entry, scope: 'course', targetId: 5 }))
    expect(readPending(academy5, store)).toBeNull()
    store.setItem('wallet-donation:42:academy:5', JSON.stringify({ ...entry, scope: 'academy', targetId: 6 }))
    expect(readPending(academy5, store)).toBeNull()
    store.setItem('wallet-donation:42:academy:5', JSON.stringify(entry))
    expect(readPending(academy5, store)).toBeNull()
    store.setItem('wallet-donation:42:5', JSON.stringify({ ...entry, scope: 'course', targetId: 9 }))
    expect(readPending(course5, store)).toBeNull()
  })

  it('returns null without a user id and writes nothing', () => {
    const anon: WalletDonationTarget = { scope: 'course', targetId: 5, userId: null }
    store.setItem('wallet-donation:42:5', JSON.stringify(entry))
    expect(pendingStorageKey(anon)).toBeNull()
    expect(legacyPendingStorageKey(anon)).toBeNull()
    expect(readPending(anon, store)).toBeNull()
    savePending(anon, entry, store)
    expect(store.data.size).toBe(1)
  })

  it('returns null for malformed stored data', () => {
    store.setItem('wallet-donation:42:course:5', '{not json')
    expect(readPending(course5, store)).toBeNull()
    store.setItem('wallet-donation:42:course:5', JSON.stringify({ key: 1, payload: {} }))
    expect(readPending(course5, store)).toBeNull()
  })

  describe('bound composable', () => {
    afterEach(() => {
      vi.unstubAllGlobals()
    })

    it('uses sessionStorage and reads the latest user id on every call', () => {
      vi.stubGlobal('sessionStorage', store)
      let userId: number | null = null
      const pending = useWalletDonationPending(() => ({ scope: 'academy', targetId: 7, userId }))
      expect(pending.readPending()).toBeNull()
      userId = 42
      pending.savePending(entry)
      expect(store.data.has('wallet-donation:42:academy:7')).toBe(true)
      expect(pending.readPending()).toEqual(entry)
      pending.clearPending()
      expect(store.data.size).toBe(0)
    })

    it('is a no-op when sessionStorage is unavailable (SSR)', () => {
      vi.stubGlobal('sessionStorage', undefined)
      const pending = useWalletDonationPending(() => course5)
      expect(pending.readPending()).toBeNull()
      expect(() => pending.savePending(entry)).not.toThrow()
      expect(() => pending.clearPending()).not.toThrow()
    })
  })
})
