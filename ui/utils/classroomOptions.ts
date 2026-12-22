import type { ClassroomOptionDTO } from '~/types/enrollment'

export interface ClassroomYearGroup {
  key: string
  label: string
  classrooms: ClassroomOptionDTO[]
}

export function groupClassroomsByYear(list: ClassroomOptionDTO[]): ClassroomYearGroup[] {
  const groups = new Map<string, ClassroomOptionDTO[]>()
  const sorted = [...list].sort((a, b) => a.display_name.localeCompare(b.display_name, 'th', { numeric: true }))

  for (const classroom of sorted) {
    const year = classroom.academic_year_name || ''
    const classrooms = groups.get(year) ?? []
    classrooms.push(classroom)
    groups.set(year, classrooms)
  }

  return [...groups.keys()]
    .sort((a, b) => {
      if (!a) return 1
      if (!b) return -1
      return b.localeCompare(a, 'th', { numeric: true })
    })
    .map(year => ({
      key: year || '__none__',
      label: year ? `ปี ${year}` : 'ไม่ระบุปี',
      classrooms: groups.get(year)!,
    }))
}
