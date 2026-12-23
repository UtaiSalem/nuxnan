import { describe, expect, it } from 'vitest'
import type { ClassroomOptionDTO } from '~/types/enrollment'
import { groupClassroomsByYear } from '~/utils/classroomOptions'

const classroom = (id: number, year: string | null, name = 'ม.1/1'): ClassroomOptionDTO => ({
  id,
  display_name: name,
  grade_level: 'ม.1',
  section: null,
  academic_year_id: null,
  academic_year_name: year,
})

describe('groupClassroomsByYear', () => {
  it('keeps identically named classrooms from different years in separate groups', () => {
    const older = classroom(1, '2568')
    const newer = classroom(2, '2569')

    expect(groupClassroomsByYear([older, newer])).toEqual([
      { key: '2569', label: 'ปี 2569', classrooms: [newer] },
      { key: '2568', label: 'ปี 2568', classrooms: [older] },
    ])
  })

  it('sorts years descending with numeric comparison', () => {
    const groups = groupClassroomsByYear([
      classroom(1, '2568'), classroom(2, '9'), classroom(3, '2569'), classroom(4, '10'),
    ])

    expect(groups.map(group => group.key)).toEqual(['2569', '2568', '10', '9'])
  })

  it('groups null and empty years under a stable key after all named years', () => {
    const missing = classroom(1, null)
    const empty = classroom(2, '')
    const named = classroom(3, '2569')

    expect(groupClassroomsByYear([missing, named, empty])).toEqual([
      { key: '2569', label: 'ปี 2569', classrooms: [named] },
      { key: '__none__', label: 'ไม่ระบุปี', classrooms: [missing, empty] },
    ])
  })

  it('sorts Thai classroom names numerically within each year', () => {
    const tenth = classroom(1, '2569', 'ม.1/10')
    const second = classroom(2, '2569', 'ม.1/2')

    expect(groupClassroomsByYear([tenth, second])[0]?.classrooms).toEqual([second, tenth])
  })

  it('returns an empty array for empty input', () => {
    expect(groupClassroomsByYear([])).toEqual([])
  })

  it('preserves the input order and classroom data', () => {
    const input = [classroom(1, '2568', 'ม.1/10'), classroom(2, '2569', 'ม.1/2'), classroom(3, '2568', 'ม.1/2')]
    const before = input.map(item => ({ ...item }))

    groupClassroomsByYear(input)

    expect(input).toEqual(before)
  })
})
