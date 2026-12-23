import { readdirSync, statSync } from 'node:fs'
import path from 'node:path'
import { describe, expect, it } from 'vitest'
import {
  ADMIN_SECTIONS,
  adminRelativePath,
  canAccessAdminPath,
  canEnterAcademyAdmin,
  canManageSection,
  canOpenAdminPath,
  canViewSection,
  findAdminSection,
  findManagePath,
  hasPermission,
  type PermissionContext,
} from '../utils/academyAdminNav'
import fixtureJson from './fixtures/academyRolePermissions.json'

const fixture = fixtureJson as Record<string, string[]>

type Role = keyof typeof fixtureJson

function ctxFor(role: Role): PermissionContext {
  return {
    isAdmin: role === 'owner',
    can: (k: string) => role === 'owner' || hasPermission(fixture[role], k),
  }
}

function visibleIds(role: Role): string[] {
  const ctx = ctxFor(role)
  return ADMIN_SECTIONS.filter(s => canViewSection(s, ctx)).map(s => s.id)
}

const ids = (list: string) => list.split(',').map(s => s.trim())

describe('academy admin gate', () => {
  it.each(['owner', 'director', 'admin', 'teacher', 'registrar', 'staff', 'finance_staff', 'card_admin'] as Role[])(
    'lets %s enter the admin area',
    role => expect(canEnterAcademyAdmin(ctxFor(role))).toBe(true),
  )

  it.each(['student', 'parent', 'guest'] as Role[])(
    'keeps %s out of the admin area',
    role => expect(canEnterAcademyAdmin(ctxFor(role))).toBe(false),
  )
})

describe('visible sections per role', () => {
  it('teacher', () => {
    expect(visibleIds('teacher')).toEqual(ids(
      'dashboard, members, courses, schedule, schedule-workload, schedule-exceptions, students, student-cards, student-card-requests, school-attendance, home-visits, at-risk, staff, announcements, elections',
    ))
  })

  it('staff', () => {
    expect(visibleIds('staff')).toEqual(ids(
      'dashboard, members, schedule, schedule-workload, schedule-exceptions, students, student-cards, at-risk, elections',
    ))
  })

  it('card_admin', () => {
    expect(visibleIds('card_admin')).toEqual(ids(
      'dashboard, members, students, student-cards, student-card-requests, at-risk',
    ))
  })

  it('finance_staff', () => {
    expect(visibleIds('finance_staff')).toEqual(ids(
      'dashboard, members, students, student-cards, at-risk, elections, revenue, settings',
    ))
  })

  it('registrar', () => {
    expect(visibleIds('registrar')).toEqual(ids(
      'dashboard, members, guardians, schedule, schedule-workload, schedule-exceptions, students, student-cards, at-risk, staff, elections, reports, activity-log',
    ))
  })

  it('director sees everything except allocations, house-assignments, sports-scores, store', () => {
    const excluded = ['allocations', 'house-assignments', 'sports-scores', 'store']
    const expected = ADMIN_SECTIONS.map(s => s.id).filter(id => !excluded.includes(id))
    expect(visibleIds('director')).toEqual(expected)
    expect(expected).toHaveLength(31)
  })

  it('owner sees all 35 sections', () => {
    expect(visibleIds('owner')).toEqual(ADMIN_SECTIONS.map(s => s.id))
    expect(ADMIN_SECTIONS).toHaveLength(35)
  })
})

describe('every page under admin/ maps to a section', () => {
  const adminDir = path.resolve(process.cwd(), 'pages/academies/[name]/admin')

  function walk(dir: string): string[] {
    return readdirSync(dir).flatMap((entry) => {
      const full = path.join(dir, entry)
      if (statSync(full).isDirectory()) return walk(full)
      return entry.endsWith('.vue') ? [full] : []
    })
  }

  function toRelativeRoute(file: string): string {
    return path.relative(adminDir, file)
      .split(path.sep)
      .join('/')
      .replace(/\.vue$/, '')
      .replace(/(^|\/)index$/, '')
      .replace(/\[[^\]]+\]/g, 'x')
  }

  it('finds a section for every admin page', () => {
    const files = walk(adminDir)
    expect(files.length).toBeGreaterThan(0)
    const unmatched = files
      .map(toRelativeRoute)
      .filter(rel => findAdminSection(rel) === null)
    expect(unmatched).toEqual([])
  })
})

describe('findAdminSection', () => {
  it.each([
    ['student-cards/requests/5', 'student-card-requests'],
    ['student-cards/5/edit', 'student-cards'],
    ['schedule-periods', 'schedule-periods'],
    ['schedule', 'schedule'],
    ['', 'dashboard'],
  ])('maps %j to %s', (rel, expected) => {
    expect(findAdminSection(rel)?.id).toBe(expected)
  })

  it('returns null for unknown paths', () => {
    expect(findAdminSection('nope')).toBeNull()
  })
})

describe('adminRelativePath', () => {
  const name = 'โรงเรียนทดสอบ'

  it('decodes percent-encoded academy names', () => {
    expect(adminRelativePath('/academies/' + encodeURIComponent(name) + '/admin/members', name)).toBe('members')
  })

  it('returns empty string for the admin root', () => {
    expect(adminRelativePath('/academies/' + encodeURIComponent(name) + '/admin', name)).toBe('')
  })

  it('returns null outside the admin area', () => {
    expect(adminRelativePath('/academies/x/feed', 'x')).toBeNull()
  })

  it('strips trailing slashes', () => {
    expect(adminRelativePath('/academies/x/admin/members/', 'x')).toBe('members')
    expect(adminRelativePath('/academies/x/admin/', 'x')).toBe('')
  })
})

describe('hasPermission', () => {
  it('treats a parent key as covering child keys', () => {
    expect(hasPermission(['courses.edit'], 'courses.edit.own')).toBe(true)
  })

  it('does not let a child key cover its parent', () => {
    expect(hasPermission(['academy.view.public'], 'academy.view')).toBe(false)
  })

  it('wildcard grants everything', () => {
    expect(hasPermission(['*'], 'anything.at.all')).toBe(true)
    expect(hasPermission(['*'], 'admin.access')).toBe(true)
  })
})

describe('registry integrity', () => {
  it('every non-dashboard, non-adminOnly section has at least one view key', () => {
    const missing = ADMIN_SECTIONS
      .filter(s => s.id !== 'dashboard' && !s.adminOnly && s.view.length === 0)
      .map(s => s.id)
    expect(missing).toEqual([])
  })

  it('no section uses academy.view', () => {
    const offenders = ADMIN_SECTIONS
      .filter(s => s.view.includes('academy.view') || (s.manage ?? []).includes('academy.view'))
      .map(s => s.id)
    expect(offenders).toEqual([])
  })
})

describe('canOpenAdminPath', () => {
  it.each([
    ['classrooms', 'staff', false],
    ['students', 'staff', true],
    ['nope', 'staff', false],
    ['nope', 'owner', true],
    ['gradebook', 'teacher', false],
    ['school-attendance', 'teacher', true],
  ] as const)('opens %s for %s: %s', (path, role, expected) => {
    expect(canOpenAdminPath(path, ctxFor(role))).toBe(expected)
  })

  it.each(['members', 'roles', 'settings'])('lets admins open %s without permission keys', path => {
    expect(canOpenAdminPath(path, { isAdmin: true, can: () => false })).toBe(true)
  })
})

describe('managePaths', () => {
  const studentsViewOnlyRoles = ['staff', 'card_admin', 'finance_staff'] as const

  it('blocks students/intake for roles with only students.view and allows owner', () => {
    expect(canAccessAdminPath('students/intake', ctxFor('owner'))).toBe(true)
    expect(canOpenAdminPath('students/intake', ctxFor('owner'))).toBe(true)
    for (const role of studentsViewOnlyRoles) {
      expect(canAccessAdminPath('students/intake', ctxFor(role))).toBe(false)
      expect(canOpenAdminPath('students/intake', ctxFor(role))).toBe(false)
    }
  })

  it('blocks students/import for roles with only students.view and allows owner', () => {
    expect(canAccessAdminPath('students/import', ctxFor('owner'))).toBe(true)
    expect(canOpenAdminPath('students/import', ctxFor('owner'))).toBe(true)
    for (const role of studentsViewOnlyRoles) {
      expect(canAccessAdminPath('students/import', ctxFor(role))).toBe(false)
      expect(canOpenAdminPath('students/import', ctxFor(role))).toBe(false)
    }
  })

  it('allows students/import-history for roles with only students.view (segment boundary)', () => {
    const studentsSection = ADMIN_SECTIONS.find(s => s.id === 'students')!
    expect(findManagePath(studentsSection, 'students/import-history')).toBeNull()
    for (const role of studentsViewOnlyRoles) {
      expect(canAccessAdminPath('students/import-history', ctxFor(role))).toBe(true)
      expect(canOpenAdminPath('students/import-history', ctxFor(role))).toBe(true)
    }
  })

  it('allows students index page for roles with only students.view', () => {
    for (const role of studentsViewOnlyRoles) {
      expect(canAccessAdminPath('students', ctxFor(role))).toBe(true)
    }
  })

  it('gates home-visits/create by home_visits.create or home_visits.manage', () => {
    const viewOnlyCtx: PermissionContext = {
      isAdmin: false,
      can: k => ['home_visits.view'].includes(k),
    }
    expect(canAccessAdminPath('home-visits', viewOnlyCtx)).toBe(true)
    expect(canAccessAdminPath('home-visits/create', viewOnlyCtx)).toBe(false)
    expect(canAccessAdminPath('home-visits/create', ctxFor('teacher'))).toBe(true)
    expect(canAccessAdminPath('home-visits/create', ctxFor('director'))).toBe(true)
  })

  it('blocks student-cards/import for roles with only students.view', () => {
    for (const role of studentsViewOnlyRoles) {
      expect(canAccessAdminPath('student-cards/import', ctxFor(role))).toBe(false)
    }
    expect(canAccessAdminPath('student-cards/import', ctxFor('owner'))).toBe(true)
    expect(canAccessAdminPath('student-cards/import', ctxFor('registrar'))).toBe(true)
  })

  it('canManageSection allows owner on all sections and returns false when manage is absent for non-admin', () => {
    const ownerCtx = ctxFor('owner')
    for (const section of ADMIN_SECTIONS) {
      expect(canManageSection(section, ownerCtx)).toBe(true)
    }
    const nonAdminWithAllKeys: PermissionContext = { isAdmin: false, can: () => true }
    const sectionsWithoutManage = ADMIN_SECTIONS.filter(s => !s.manage?.length)
    expect(sectionsWithoutManage.length).toBeGreaterThan(0)
    for (const section of sectionsWithoutManage) {
      expect(canManageSection(section, nonAdminWithAllKeys)).toBe(false)
    }
  })

  it('maps every managePath back to its own section via findAdminSection', () => {
    const sectionsWithManagePaths = ADMIN_SECTIONS.filter(s => s.managePaths?.length)
    expect(sectionsWithManagePaths.length).toBeGreaterThan(0)
    for (const section of sectionsWithManagePaths) {
      for (const mp of section.managePaths!) {
        expect(findAdminSection(mp.path)?.id).toBe(section.id)
      }
    }
  })

  it('does not register any courses path in managePaths', () => {
    expect(ADMIN_SECTIONS.flatMap(s => s.managePaths ?? []).some(mp => mp.path.startsWith('courses'))).toBe(false)
  })
})
