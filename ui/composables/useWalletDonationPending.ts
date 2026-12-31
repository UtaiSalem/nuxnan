// Pending wallet donations survive a dropped connection in sessionStorage so the
// donor can retry with the same Idempotency-Key instead of being charged twice.
// Shared by the course and academy donation flows (SupportDonationModal.vue).

export type WalletDonationScope = 'academy' | 'course'

export interface PendingWalletDonation {
  key: string
  payload: {
    amount: string
    purpose?: string
    anonymous: boolean
    donor_display_name?: string
  }
}

export interface WalletDonationTarget {
  scope: WalletDonationScope
  targetId: number
  userId: number | string | null | undefined
}

// Minimal Storage surface so tests can pass an in-memory store.
export type PendingStorage = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>

// What actually lands in storage: the entry plus the target it belongs to.
// scope/targetId stay out of entry.payload because that object is the request body.
interface StoredPendingWalletDonation extends PendingWalletDonation {
  scope?: WalletDonationScope
  targetId?: number
}

function resolveStorage(storage?: PendingStorage | null): PendingStorage | null {
  if (storage !== undefined) return storage
  try {
    return typeof sessionStorage !== 'undefined' ? sessionStorage : null
  } catch {
    return null
  }
}

export function pendingStorageKey(target: WalletDonationTarget): string | null {
  if (!target.userId) return null
  return `wallet-donation:${target.userId}:${target.scope}:${target.targetId}`
}

// Before the scope was added to the key, only the course flow could write it
// (wallet was course-only), so the legacy key is meaningful for courses only.
// Never resolve it for an academy: it would point at a course with the same id.
export function legacyPendingStorageKey(target: WalletDonationTarget): string | null {
  if (!target.userId || target.scope !== 'course') return null
  return `wallet-donation:${target.userId}:${target.targetId}`
}

function parseEntry(raw: string): StoredPendingWalletDonation | null {
  try {
    const parsed = JSON.parse(raw)
    if (parsed && typeof parsed.key === 'string' && parsed.payload && typeof parsed.payload.amount === 'string') {
      return parsed as StoredPendingWalletDonation
    }
    return null
  } catch {
    return null
  }
}

function toEntry(stored: StoredPendingWalletDonation): PendingWalletDonation {
  return { key: stored.key, payload: stored.payload }
}

export function readPending(target: WalletDonationTarget, storage?: PendingStorage | null): PendingWalletDonation | null {
  const store = resolveStorage(storage)
  const storageKey = pendingStorageKey(target)
  if (!store || !storageKey) return null
  try {
    const raw = store.getItem(storageKey)
    if (raw) {
      const stored = parseEntry(raw)
      if (!stored) return null
      if (stored.scope !== target.scope || Number(stored.targetId) !== target.targetId) return null
      return toEntry(stored)
    }

    const legacyKey = legacyPendingStorageKey(target)
    if (!legacyKey) return null
    const legacyRaw = store.getItem(legacyKey)
    if (!legacyRaw) return null
    const legacy = parseEntry(legacyRaw)
    if (!legacy) return null
    if ((legacy.scope !== undefined && legacy.scope !== target.scope)
      || (legacy.targetId !== undefined && Number(legacy.targetId) !== target.targetId)) {
      return null
    }
    const entry = toEntry(legacy)
    // Move it under the scoped key so later reads/clears only need one key.
    writeEntry(store, storageKey, target, entry)
    store.removeItem(legacyKey)
    return entry
  } catch {
    return null
  }
}

function writeEntry(store: PendingStorage, storageKey: string, target: WalletDonationTarget, entry: PendingWalletDonation) {
  const stored: StoredPendingWalletDonation = { ...entry, scope: target.scope, targetId: target.targetId }
  store.setItem(storageKey, JSON.stringify(stored))
}

export function savePending(target: WalletDonationTarget, entry: PendingWalletDonation, storage?: PendingStorage | null): void {
  const store = resolveStorage(storage)
  const storageKey = pendingStorageKey(target)
  if (!store || !storageKey) return
  try {
    writeEntry(store, storageKey, target, entry)
  } catch {
    // ignore storage errors
  }
}

export function clearPending(target: WalletDonationTarget, storage?: PendingStorage | null): void {
  const store = resolveStorage(storage)
  if (!store) return
  const keys = [pendingStorageKey(target), legacyPendingStorageKey(target)]
  for (const storageKey of keys) {
    if (!storageKey) continue
    try {
      store.removeItem(storageKey)
    } catch {
      // ignore storage errors
    }
  }
}

// Bound helpers for components: the getter is read on every call so the
// current user id (which can arrive after fetchUser()) is always used.
export const useWalletDonationPending = (getTarget: () => WalletDonationTarget) => ({
  pendingStorageKey: () => pendingStorageKey(getTarget()),
  legacyPendingStorageKey: () => legacyPendingStorageKey(getTarget()),
  readPending: () => readPending(getTarget()),
  savePending: (entry: PendingWalletDonation) => savePending(getTarget(), entry),
  clearPending: () => clearPending(getTarget()),
})
