import { afterEach, describe, expect, it, vi } from 'vitest'
import { usePosts } from '~/composables/usePosts'

vi.mock('~/stores/auth', () => ({ useAuthStore: () => ({ setPoints: vi.fn(), deductPoints: vi.fn() }) }))

afterEach(() => vi.unstubAllGlobals())

const sentForm = async (options: Parameters<ReturnType<typeof usePosts>['createPost']>[1]) => {
  const post = vi.fn().mockResolvedValue({ success: true })
  vi.stubGlobal('ref', (value: unknown) => ({ value }))
  vi.stubGlobal('useFeedStore', () => ({ addPost: vi.fn() }))
  vi.stubGlobal('useApi', () => ({ post }))
  await usePosts().createPost('ข้อความ', options)
  expect(post).toHaveBeenCalledTimes(1)
  return Object.fromEntries(post.mock.calls[0][1] as FormData)
}

describe('creating a poll post from the feed', () => {
  it('sends every poll setting the form offers', async () => {
    expect(await sentForm({
      is_poll: true,
      poll_title: 'เลือกอะไรดี',
      poll_options: ['ก', 'ข'],
      poll_duration: 24,
      poll_points_pool: 12000,
      poll_max_votes: 20,
    })).toMatchObject({
      is_poll: '1',
      poll_title: 'เลือกอะไรดี',
      'poll_options[0]': 'ก',
      'poll_options[1]': 'ข',
      poll_duration: '24',
      poll_points_pool: '12000',
      poll_max_votes: '20',
    })
  })

  it('sends a voter limit of 0 so the server can reject it', async () => {
    expect(await sentForm({ is_poll: true, poll_max_votes: 0 })).toMatchObject({ poll_max_votes: '0' })
  })

  it('sends no poll settings with an ordinary post', async () => {
    expect(Object.keys(await sentForm({ poll_max_votes: 20 })).filter(key => key.includes('poll'))).toEqual([])
  })
})
