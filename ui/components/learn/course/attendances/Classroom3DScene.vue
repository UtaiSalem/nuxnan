<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import * as THREE from 'three'
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js'
import gsap from 'gsap'
import { Icon } from '@iconify/vue'
import {
  type SeatData,
  ATTENDANCE_STATUS,
  buildSummary,
  isArriving,
} from '~/composables/useAttendanceStatus'

interface BoardClock {
  range: string
  label: string
  value: string
  tone: string
}

interface DoorState {
  canCheckIn: boolean
  willBeLate: boolean
  reason?: string
  countdown?: number
}

interface Props {
  seats: SeatData[]
  cols: number
  rows: number
  isCourseAdmin: boolean
  serverTimeMs: number
  selectedMemberId: number | null
  authMemberId: number | null
  title: string
  subtitle: string
  clock: BoardClock | null
  teacher: { name: string; avatar: string | null } | null
  doorState: DoorState | null
  checkingIn?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  checkingIn: false,
})

const emit = defineEmits<{
  (e: 'select', memberId: number): void
  (e: 'door-click'): void
  (e: 'webgl-unavailable'): void
}>()

const containerRef = ref<HTMLDivElement | null>(null)
const canvasHostRef = ref<HTMLDivElement | null>(null)
const activeCamera = ref<'overview' | 'teacher' | 'back' | 'top' | 'my-seat'>('overview')
const hoveredSeat = ref<SeatData | null>(null)
const webglError = ref(false)
const isFullscreen = ref(false)

function toggleFullscreen() {
  isFullscreen.value = !isFullscreen.value
}

function handleKeydown(event: KeyboardEvent) {
  if (event.key === 'Escape' && isFullscreen.value) {
    isFullscreen.value = false
  }
}

watch(isFullscreen, (expanded) => {
  if (typeof document !== 'undefined') {
    document.body.style.overflow = expanded ? 'hidden' : ''
  }
})

const summary = computed(() => buildSummary(props.seats))
const mySeat = computed(() =>
  props.authMemberId ? props.seats.find(s => s.course_member_id === props.authMemberId) ?? null : null,
)

// ─── Three.js Runtime Handles ─────────────────────────
let renderer: THREE.WebGLRenderer | null = null
let scene: THREE.Scene | null = null
let camera: THREE.PerspectiveCamera | null = null
let controls: OrbitControls | null = null
let resizeObserver: ResizeObserver | null = null
let rafId: number | null = null
const raycaster = new THREE.Raycaster()
const pointer = new THREE.Vector2()

// Shared textures/materials/objects for updates & disposal
let blackboardCanvas: HTMLCanvasElement | null = null
let blackboardTexture: THREE.CanvasTexture | null = null
let doorPivot: THREE.Group | null = null
let doorWorldZ = -4
let roomWidth = 14
let roomDepth = 14
let activeDoorUsers = 0

interface WalkingAgent {
  group: THREE.Group
  leftLeg: THREE.Mesh
  rightLeg: THREE.Mesh
  leftArm: THREE.Mesh
  rightArm: THREE.Mesh
  phase: number
  isWalking: boolean
}
const walkingAgents: WalkingAgent[] = []
let teacherAgent: WalkingAgent | null = null
let teacherTimeline: gsap.core.Timeline | null = null

interface SeatRig {
  seat: SeatData
  group: THREE.Group
  worldPos: THREE.Vector3
  hitMesh: THREE.Mesh
  avatarGroup: THREE.Group
  leaveCard: THREE.Mesh
  statusRing: THREE.Mesh
  labelSprite: THREE.Sprite
  labelCanvas: HTMLCanvasElement
  labelTexture: THREE.CanvasTexture
  lastStatus: number
  lastSelected: boolean
  avatarImg: HTMLImageElement | null
}

const seatRigs = new Map<number, SeatRig>()
const hitMeshes: THREE.Mesh[] = []
const animatedAvatars: Array<{ group: THREE.Group; phase: number; baseY: number }> = []
let hoveredMemberId: number | null = null

// ─── Procedural Textures ──────────────────────────────
function createWoodFloorTexture(): THREE.CanvasTexture {
  const c = document.createElement('canvas')
  c.width = 512
  c.height = 512
  const ctx = c.getContext('2d')!
  ctx.fillStyle = '#c89d6c'
  ctx.fillRect(0, 0, 512, 512)

  const plankCount = 8
  const plankH = 512 / plankCount
  for (let i = 0; i < plankCount; i++) {
    const shade = (i % 3) * 8 - 8
    ctx.fillStyle = `rgb(${198 + shade}, ${152 + shade}, ${104 + shade})`
    ctx.fillRect(0, i * plankH, 512, plankH - 2)
    // Subtle grain lines
    ctx.strokeStyle = 'rgba(92, 56, 28, 0.12)'
    ctx.lineWidth = 1
    for (let g = 0; g < 5; g++) {
      const gy = i * plankH + 8 + g * 11
      ctx.beginPath()
      ctx.moveTo(0, gy)
      ctx.bezierCurveTo(170, gy + 2, 340, gy - 2, 512, gy)
      ctx.stroke()
    }
    // Plank seam
    ctx.fillStyle = 'rgba(72, 44, 22, 0.35)'
    ctx.fillRect(0, (i + 1) * plankH - 2, 512, 2)
    const offset = (i % 2) * 256 + 128
    ctx.fillRect(offset % 512, i * plankH, 2, plankH)
  }

  const tex = new THREE.CanvasTexture(c)
  tex.wrapS = THREE.RepeatWrapping
  tex.wrapT = THREE.RepeatWrapping
  tex.repeat.set(4, 4)
  tex.colorSpace = THREE.SRGBColorSpace
  return tex
}

function drawBlackboard() {
  if (!blackboardCanvas || !blackboardTexture) return
  const ctx = blackboardCanvas.getContext('2d')!
  const w = blackboardCanvas.width
  const h = blackboardCanvas.height

  // Deep slate-green chalkboard gradient
  const grad = ctx.createLinearGradient(0, 0, w, h)
  grad.addColorStop(0, '#18392b')
  grad.addColorStop(0.5, '#1e4635')
  grad.addColorStop(1, '#143024')
  ctx.fillStyle = grad
  ctx.fillRect(0, 0, w, h)

  // Subtle chalk dust clouds
  ctx.fillStyle = 'rgba(255,255,255,0.03)'
  for (let i = 0; i < 16; i++) {
    ctx.beginPath()
    ctx.arc(80 + (i * 63) % (w - 160), 70 + (i * 47) % (h - 140), 40 + (i % 4) * 18, 0, Math.PI * 2)
    ctx.fill()
  }

  // Title
  ctx.textAlign = 'center'
  ctx.fillStyle = '#f8fafc'
  ctx.font = '700 44px "Prompt", "Sarabun", system-ui, sans-serif'
  const titleText = (props.title || 'ห้องเรียนเช็คชื่อ 3 มิติ').slice(0, 42)
  ctx.fillText(titleText, w / 2, 86)

  // Subtitle + time range
  ctx.fillStyle = '#a7f3d0'
  ctx.font = '500 28px "Prompt", "Sarabun", system-ui, sans-serif'
  const subLine = [props.subtitle, props.clock?.range].filter(Boolean).join('  •  ')
  if (subLine) {
    ctx.fillText(subLine, w / 2, 136)
  }

  // Divider chalk line
  ctx.strokeStyle = 'rgba(255,255,255,0.22)'
  ctx.lineWidth = 2
  ctx.beginPath()
  ctx.moveTo(110, 166)
  ctx.lineTo(w - 110, 166)
  ctx.stroke()

  // Live countdown / status pill
  if (props.clock) {
    const toneColors: Record<string, string> = {
      emerald: '#34d399',
      amber: '#fbbf24',
      red: '#f87171',
      sky: '#38bdf8',
      gray: '#cbd5e1',
    }
    ctx.fillStyle = toneColors[props.clock.tone] || '#e2e8f0'
    ctx.font = '700 34px "Prompt", "Sarabun", system-ui, sans-serif'
    const clockLine = props.clock.value ? `${props.clock.label}  ${props.clock.value}` : props.clock.label
    ctx.fillText(clockLine, w / 2, 224)
  }

  // Attendance summary chips at bottom of blackboard
  const s = summary.value
  const chips = [
    { label: `มา ${s.present}`, color: '#34d399' },
    { label: `สาย ${s.late}`, color: '#fbbf24' },
    { label: `ลา ${s.leave}`, color: '#38bdf8' },
    { label: `ขาด ${s.absent}`, color: '#f87171' },
  ]
  const chipW = 180
  const gap = 24
  const startX = (w - (chips.length * chipW + (chips.length - 1) * gap)) / 2
  chips.forEach((chip, idx) => {
    const cx = startX + idx * (chipW + gap)
    const cy = 268
    ctx.fillStyle = 'rgba(15, 23, 42, 0.42)'
    ctx.beginPath()
    ctx.roundRect(cx, cy, chipW, 56, 14)
    ctx.fill()
    ctx.strokeStyle = chip.color
    ctx.lineWidth = 2.5
    ctx.stroke()

    ctx.fillStyle = chip.color
    ctx.font = '700 28px "Prompt", "Sarabun", system-ui, sans-serif'
    ctx.fillText(chip.label, cx + chipW / 2, cy + 38)
  })

  blackboardTexture.needsUpdate = true
}

function drawSeatLabel(rig: SeatRig) {
  const ctx = rig.labelCanvas.getContext('2d')!
  const w = rig.labelCanvas.width
  const h = rig.labelCanvas.height
  ctx.clearRect(0, 0, w, h)

  const seat = rig.seat
  const isMe = props.authMemberId !== null && seat.course_member_id === props.authMemberId
  const isSelected = props.selectedMemberId === seat.course_member_id || hoveredMemberId === seat.course_member_id

  const statusMeta: Record<number, { color: string; bg: string; label: string }> = {
    [ATTENDANCE_STATUS.PRESENT]: { color: '#10b981', bg: 'rgba(6, 78, 59, 0.92)', label: 'มา' },
    [ATTENDANCE_STATUS.LATE]: { color: '#f59e0b', bg: 'rgba(120, 53, 15, 0.92)', label: 'สาย' },
    [ATTENDANCE_STATUS.LEAVE]: { color: '#38bdf8', bg: 'rgba(12, 74, 110, 0.92)', label: 'ลา' },
    [ATTENDANCE_STATUS.ABSENT]: { color: '#94a3b8', bg: 'rgba(30, 41, 59, 0.82)', label: 'ว่าง' },
  }
  const meta = statusMeta[seat.status] ?? statusMeta[0]

  // Card pill
  ctx.fillStyle = isMe ? 'rgba(97, 93, 250, 0.95)' : meta.bg
  ctx.beginPath()
  ctx.roundRect(8, 12, w - 16, h - 24, 24)
  ctx.fill()

  ctx.strokeStyle = isSelected ? '#41efff' : isMe ? '#a5b4fc' : meta.color
  ctx.lineWidth = isSelected || isMe ? 6 : 3
  ctx.stroke()

  // Avatar circle on left
  const avX = 52
  const avY = h / 2
  const avR = 26
  ctx.save()
  ctx.beginPath()
  ctx.arc(avX, avY, avR, 0, Math.PI * 2)
  ctx.closePath()
  ctx.clip()
  if (rig.avatarImg && rig.avatarImg.complete && rig.avatarImg.naturalWidth > 0) {
    ctx.drawImage(rig.avatarImg, avX - avR, avY - avR, avR * 2, avR * 2)
  } else {
    ctx.fillStyle = meta.color
    ctx.fillRect(avX - avR, avY - avR, avR * 2, avR * 2)
    ctx.fillStyle = '#ffffff'
    ctx.font = '700 24px "Prompt", system-ui, sans-serif'
    ctx.textAlign = 'center'
    ctx.textBaseline = 'middle'
    ctx.fillText(String(seat.seat_number), avX, avY + 1)
  }
  ctx.restore()

  // Seat number + name
  ctx.textAlign = 'left'
  ctx.textBaseline = 'alphabetic'
  ctx.fillStyle = '#ffffff'
  ctx.font = '700 26px "Prompt", "Sarabun", system-ui, sans-serif'
  const shortName = (seat.name || `ที่นั่ง ${seat.seat_number}`).slice(0, 14)
  ctx.fillText(shortName, 90, 52)

  // Sub-line: seat # + status
  ctx.fillStyle = '#e2e8f0'
  ctx.font = '600 21px "Prompt", "Sarabun", system-ui, sans-serif'
  const subText = `#${seat.seat_number} • ${isMe ? 'ฉัน • ' : ''}${meta.label}${seat.time_in ? ` ${seat.time_in.slice(0, 5)}` : ''}`
  ctx.fillText(subText, 90, 82)

  rig.labelTexture.needsUpdate = true
}

// ─── 3D Prefab Builders ───────────────────────────────
const HAIR_PALETTE = [0x1e1b18, 0x2c221e, 0x3b281c, 0x18181b, 0x452c1e]
const SKIN_PALETTE = [0xf5cfa6, 0xebbc8d, 0xf2c9a0, 0xdfa97a, 0xf7d6b5]
const SHIRT_ACCENTS = [0xf8fafc, 0xf1f5f9, 0xeff6ff, 0xf0fdf4]

function resolveStudentGender(seat: SeatData): 'male' | 'female' {
  const rawGender = (seat as SeatData & { gender?: string | number | null }).gender
  if (rawGender !== undefined && rawGender !== null && rawGender !== '') {
    const g = String(rawGender).toLowerCase().trim()
    if (g === 'female' || g === 'f' || g === '2' || g === 'หญิง') return 'female'
    if (g === 'male' || g === 'm' || g === '1' || g === 'ชาย') return 'male'
  }
  const name = (seat.name || '').trim()
  if (/^(ด\.ญ\.|เด็กหญิง|น\.ส\.|นางสาว|นาง|miss\b|ms\.|mrs\.)/i.test(name)) return 'female'
  if (/^(ด\.ช\.|เด็กชาย|นาย|mr\.)/i.test(name)) return 'male'
  return seat.seat_number % 2 === 0 ? 'female' : 'male'
}

function buildStudentCharacter(seatNumber: number, status: number, gender: 'male' | 'female' = 'male'): THREE.Group {
  const g = new THREE.Group()
  const skinColor = SKIN_PALETTE[seatNumber % SKIN_PALETTE.length]
  const hairColor = HAIR_PALETTE[seatNumber % HAIR_PALETTE.length]
  const shirtColor = SHIRT_ACCENTS[seatNumber % SHIRT_ACCENTS.length]
  const accentColor = status === ATTENDANCE_STATUS.LATE ? 0xf59e0b : 0x10b981
  const isFemale = gender === 'female'

  const skinMat = new THREE.MeshStandardMaterial({ color: skinColor, roughness: 0.65 })
  const hairMat = new THREE.MeshStandardMaterial({ color: hairColor, roughness: 0.8 })
  const shirtMat = new THREE.MeshStandardMaterial({ color: shirtColor, roughness: 0.7 })
  const bottomMat = new THREE.MeshStandardMaterial({ color: isFemale ? 0x1e3a5f : 0x1e293b, roughness: 0.82 })
  const tieMat = new THREE.MeshStandardMaterial({ color: accentColor, roughness: 0.5 })

  // Seated hips & skirt/pants
  const hips = new THREE.Mesh(
    isFemale ? new THREE.BoxGeometry(0.46, 0.17, 0.4) : new THREE.BoxGeometry(0.42, 0.16, 0.36),
    bottomMat,
  )
  hips.position.set(0, 0.52, 0.08)
  hips.castShadow = true
  g.add(hips)

  // Lower legs (skin calves + white socks for female skirt silhouette, navy trousers for male)
  for (const lx of [-0.11, 0.11]) {
    const leg = new THREE.Mesh(
      new THREE.CylinderGeometry(isFemale ? 0.056 : 0.065, isFemale ? 0.048 : 0.055, 0.42, 10),
      isFemale ? skinMat : bottomMat,
    )
    leg.position.set(lx, 0.24, -0.05)
    leg.castShadow = true
    g.add(leg)
  }

  // Torso (neat uniform shirt / blouse)
  const torso = new THREE.Mesh(new THREE.CapsuleGeometry(isFemale ? 0.175 : 0.19, 0.28, 6, 12), shirtMat)
  torso.position.set(0, 0.82, 0.12)
  torso.scale.set(isFemale ? 1.0 : 1.08, 1, 0.78)
  torso.castShadow = true
  g.add(torso)

  // Necktie (male) or ribbon bow (female)
  if (isFemale) {
    const bowLeft = new THREE.Mesh(new THREE.ConeGeometry(0.055, 0.09, 4), tieMat)
    bowLeft.position.set(-0.045, 0.96, -0.03)
    bowLeft.rotation.z = -Math.PI / 2
    g.add(bowLeft)
    const bowRight = new THREE.Mesh(new THREE.ConeGeometry(0.055, 0.09, 4), tieMat)
    bowRight.position.set(0.045, 0.96, -0.03)
    bowRight.rotation.z = Math.PI / 2
    g.add(bowRight)
  } else {
    const tie = new THREE.Mesh(new THREE.BoxGeometry(0.07, 0.24, 0.03), tieMat)
    tie.position.set(0, 0.81, -0.03)
    g.add(tie)
  }

  // Arms resting forward toward desk
  for (const side of [-1, 1]) {
    const arm = new THREE.Mesh(new THREE.CapsuleGeometry(isFemale ? 0.05 : 0.055, 0.26, 4, 8), shirtMat)
    arm.position.set(side * (isFemale ? 0.205 : 0.22), 0.78, -0.04)
    arm.rotation.x = Math.PI / 2.6
    arm.rotation.z = side * 0.15
    arm.castShadow = true
    g.add(arm)

    const hand = new THREE.Mesh(new THREE.SphereGeometry(0.048, 8, 8), skinMat)
    hand.position.set(side * 0.17, 0.74, -0.22)
    g.add(hand)
  }

  // Neck + Head
  const neck = new THREE.Mesh(new THREE.CylinderGeometry(0.056, 0.066, 0.09, 10), skinMat)
  neck.position.set(0, 1.07, 0.1)
  g.add(neck)

  const head = new THREE.Mesh(new THREE.SphereGeometry(isFemale ? 0.165 : 0.17, 16, 16), skinMat)
  head.position.set(0, 1.24, 0.1)
  head.castShadow = true
  g.add(head)

  // Hair: short cropped (male) vs longer side locks + ponytail & ribbon (female)
  const hair = new THREE.Mesh(
    new THREE.SphereGeometry(isFemale ? 0.178 : 0.182, 16, 12, 0, Math.PI * 2, 0, Math.PI * (isFemale ? 0.68 : 0.58)),
    hairMat,
  )
  hair.position.set(0, 1.26, 0.11)
  hair.rotation.x = -0.18
  hair.castShadow = true
  g.add(hair)

  if (isFemale) {
    // Side locks framing face
    for (const side of [-1, 1]) {
      const lock = new THREE.Mesh(new THREE.CapsuleGeometry(0.045, 0.16, 4, 8), hairMat)
      lock.position.set(side * 0.145, 1.15, 0.12)
      lock.castShadow = true
      g.add(lock)
    }
    // Back ponytail + colored hair tie
    const ponytail = new THREE.Mesh(new THREE.CapsuleGeometry(0.055, 0.22, 4, 8), hairMat)
    ponytail.position.set(0, 1.12, 0.29)
    ponytail.rotation.x = 0.25
    ponytail.castShadow = true
    g.add(ponytail)

    const ribbon = new THREE.Mesh(new THREE.TorusGeometry(0.048, 0.016, 6, 12), tieMat)
    ribbon.position.set(0, 1.22, 0.27)
    ribbon.rotation.x = Math.PI / 2.2
    g.add(ribbon)
  }

  return g
}

function buildWalkingCharacter(seatNumber: number, status: number, gender: 'male' | 'female' = 'male'): WalkingAgent {
  const g = new THREE.Group()
  const skinColor = SKIN_PALETTE[seatNumber % SKIN_PALETTE.length]
  const hairColor = HAIR_PALETTE[seatNumber % HAIR_PALETTE.length]
  const shirtColor = SHIRT_ACCENTS[seatNumber % SHIRT_ACCENTS.length]
  const accentColor = status === ATTENDANCE_STATUS.LATE ? 0xf59e0b : 0x10b981
  const isFemale = gender === 'female'

  const skinMat = new THREE.MeshStandardMaterial({ color: skinColor, roughness: 0.65 })
  const hairMat = new THREE.MeshStandardMaterial({ color: hairColor, roughness: 0.8 })
  const shirtMat = new THREE.MeshStandardMaterial({ color: shirtColor, roughness: 0.7 })
  const bottomMat = new THREE.MeshStandardMaterial({ color: isFemale ? 0x1e3a5f : 0x1e293b, roughness: 0.82 })
  const tieMat = new THREE.MeshStandardMaterial({ color: accentColor, roughness: 0.5 })

  const leftLeg = new THREE.Mesh(
    new THREE.CylinderGeometry(isFemale ? 0.058 : 0.068, isFemale ? 0.048 : 0.056, 0.62, 10),
    isFemale ? skinMat : bottomMat,
  )
  leftLeg.position.set(-0.1, 0.34, 0)
  leftLeg.castShadow = true
  g.add(leftLeg)

  const rightLeg = new THREE.Mesh(
    new THREE.CylinderGeometry(isFemale ? 0.058 : 0.068, isFemale ? 0.048 : 0.056, 0.62, 10),
    isFemale ? skinMat : bottomMat,
  )
  rightLeg.position.set(0.1, 0.34, 0)
  rightLeg.castShadow = true
  g.add(rightLeg)

  // Pleated school skirt for female students
  if (isFemale) {
    const skirt = new THREE.Mesh(new THREE.CylinderGeometry(0.17, 0.27, 0.34, 14), bottomMat)
    skirt.position.set(0, 0.58, 0)
    skirt.castShadow = true
    g.add(skirt)
  }

  const torso = new THREE.Mesh(new THREE.CapsuleGeometry(isFemale ? 0.175 : 0.19, 0.32, 6, 12), shirtMat)
  torso.position.set(0, 0.92, 0)
  torso.scale.set(isFemale ? 1.0 : 1.08, 1, 0.78)
  torso.castShadow = true
  g.add(torso)

  if (isFemale) {
    const bow = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.06, 0.03), tieMat)
    bow.position.set(0, 1.04, 0.145)
    g.add(bow)
  } else {
    const tie = new THREE.Mesh(new THREE.BoxGeometry(0.07, 0.24, 0.03), tieMat)
    tie.position.set(0, 0.92, 0.14)
    g.add(tie)
  }

  const leftArm = new THREE.Mesh(new THREE.CapsuleGeometry(isFemale ? 0.05 : 0.055, 0.32, 4, 8), shirtMat)
  leftArm.position.set(isFemale ? -0.22 : -0.24, 0.86, 0)
  leftArm.castShadow = true
  g.add(leftArm)

  const rightArm = new THREE.Mesh(new THREE.CapsuleGeometry(isFemale ? 0.05 : 0.055, 0.32, 4, 8), shirtMat)
  rightArm.position.set(isFemale ? 0.22 : 0.24, 0.86, 0)
  rightArm.castShadow = true
  g.add(rightArm)

  const neck = new THREE.Mesh(new THREE.CylinderGeometry(0.056, 0.066, 0.09, 10), skinMat)
  neck.position.set(0, 1.2, 0)
  g.add(neck)

  const head = new THREE.Mesh(new THREE.SphereGeometry(isFemale ? 0.165 : 0.17, 16, 16), skinMat)
  head.position.set(0, 1.37, 0)
  head.castShadow = true
  g.add(head)

  const hair = new THREE.Mesh(
    new THREE.SphereGeometry(isFemale ? 0.178 : 0.182, 16, 12, 0, Math.PI * 2, 0, Math.PI * (isFemale ? 0.68 : 0.58)),
    hairMat,
  )
  hair.position.set(0, 1.39, -0.01)
  hair.rotation.x = 0.18
  hair.castShadow = true
  g.add(hair)

  if (isFemale) {
    for (const side of [-1, 1]) {
      const lock = new THREE.Mesh(new THREE.CapsuleGeometry(0.045, 0.16, 4, 8), hairMat)
      lock.position.set(side * 0.145, 1.28, -0.02)
      lock.castShadow = true
      g.add(lock)
    }
    const ponytail = new THREE.Mesh(new THREE.CapsuleGeometry(0.055, 0.22, 4, 8), hairMat)
    ponytail.position.set(0, 1.25, -0.19)
    ponytail.rotation.x = -0.25
    ponytail.castShadow = true
    g.add(ponytail)

    const ribbon = new THREE.Mesh(new THREE.TorusGeometry(0.048, 0.016, 6, 12), tieMat)
    ribbon.position.set(0, 1.35, -0.17)
    ribbon.rotation.x = Math.PI / 2.2
    g.add(ribbon)
  }

  return { group: g, leftLeg, rightLeg, leftArm, rightArm, phase: 0, isWalking: true }
}

function buildTeacherCharacter(): WalkingAgent {
  const g = new THREE.Group()
  const skinMat = new THREE.MeshStandardMaterial({ color: 0xf1c294, roughness: 0.65 })
  const hairMat = new THREE.MeshStandardMaterial({ color: 0x1e1b18, roughness: 0.8 })
  const blazerMat = new THREE.MeshStandardMaterial({ color: 0x1e3a8a, roughness: 0.65 }) // Smart navy teacher blazer
  const shirtMat = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.6 })
  const tieMat = new THREE.MeshStandardMaterial({ color: 0xe11d48, roughness: 0.5 })
  const pantsMat = new THREE.MeshStandardMaterial({ color: 0x0f172a, roughness: 0.85 })

  const leftLeg = new THREE.Mesh(new THREE.CylinderGeometry(0.072, 0.06, 0.66, 10), pantsMat)
  leftLeg.position.set(-0.105, 0.35, 0)
  leftLeg.castShadow = true
  g.add(leftLeg)

  const rightLeg = new THREE.Mesh(new THREE.CylinderGeometry(0.072, 0.06, 0.66, 10), pantsMat)
  rightLeg.position.set(0.105, 0.35, 0)
  rightLeg.castShadow = true
  g.add(rightLeg)

  const torso = new THREE.Mesh(new THREE.CapsuleGeometry(0.205, 0.35, 6, 12), blazerMat)
  torso.position.set(0, 0.96, 0)
  torso.scale.set(1.12, 1, 0.8)
  torso.castShadow = true
  g.add(torso)

  // Inner white shirt V + red tie
  const shirtFront = new THREE.Mesh(new THREE.BoxGeometry(0.12, 0.28, 0.03), shirtMat)
  shirtFront.position.set(0, 0.98, 0.155)
  g.add(shirtFront)

  const tie = new THREE.Mesh(new THREE.BoxGeometry(0.055, 0.25, 0.035), tieMat)
  tie.position.set(0, 0.96, 0.165)
  g.add(tie)

  const leftArm = new THREE.Mesh(new THREE.CapsuleGeometry(0.058, 0.34, 4, 8), blazerMat)
  leftArm.position.set(-0.26, 0.9, 0)
  leftArm.castShadow = true
  g.add(leftArm)

  const rightArm = new THREE.Mesh(new THREE.CapsuleGeometry(0.058, 0.34, 4, 8), blazerMat)
  rightArm.position.set(0.26, 0.9, 0)
  rightArm.castShadow = true
  g.add(rightArm)

  const neck = new THREE.Mesh(new THREE.CylinderGeometry(0.064, 0.074, 0.09, 10), skinMat)
  neck.position.set(0, 1.26, 0)
  g.add(neck)

  const head = new THREE.Mesh(new THREE.SphereGeometry(0.178, 16, 16), skinMat)
  head.position.set(0, 1.44, 0)
  head.castShadow = true
  g.add(head)

  const hair = new THREE.Mesh(
    new THREE.SphereGeometry(0.19, 16, 12, 0, Math.PI * 2, 0, Math.PI * 0.58),
    hairMat,
  )
  hair.position.set(0, 1.46, -0.01)
  hair.rotation.x = 0.18
  hair.castShadow = true
  g.add(hair)

  g.scale.setScalar(1.06)
  return { group: g, leftLeg, rightLeg, leftArm, rightArm, phase: 0, isWalking: false }
}

function startTeacherPatrol() {
  if (!teacherAgent || !scene) return
  teacherTimeline?.kill()

  const agent = teacherAgent
  const frontZ = -roomDepth / 2
  const patrolFrontZ = frontZ + 2.95
  const leftPaceX = -Math.min(roomWidth * 0.28, 3.2)
  const rightPaceX = Math.min(roomWidth * 0.28, 3.2)

  const walkSegment = (tl: gsap.core.Timeline, toX: number, toZ: number, speed = 1.65) => {
    tl.add(() => {
      const dx = toX - agent.group.position.x
      const dz = toZ - agent.group.position.z
      if (Math.hypot(dx, dz) > 0.05) {
        gsap.to(agent.group.rotation, { y: Math.atan2(dx, dz), duration: 0.22, ease: 'power1.out' })
      }
      agent.isWalking = true
    })
    tl.to(agent.group.position, {
      x: toX,
      z: toZ,
      duration: 1.5,
      ease: 'none',
      onStart() {
        const dx = toX - agent.group.position.x
        const dz = toZ - agent.group.position.z
        const dist = Math.hypot(dx, dz)
        this.duration(Math.max(0.55, dist / speed))
      },
    })
    tl.add(() => {
      agent.isWalking = false
    })
  }

  const runNextCycle = () => {
    if (!teacherAgent || !scene) return
    const tl = gsap.timeline({
      onComplete: () => {
        runNextCycle()
      },
    })
    teacherTimeline = tl

    // 1) Pace across front of classroom & face students to lecture
    walkSegment(tl, rightPaceX * 0.7, patrolFrontZ)
    tl.to(agent.group.rotation, { y: 0, duration: 0.28, ease: 'power1.out' }) // Face students (+Z)
    tl.to({}, { duration: 1.8 })

    walkSegment(tl, leftPaceX * 0.55, patrolFrontZ)
    tl.to(agent.group.rotation, { y: 0, duration: 0.28, ease: 'power1.out' })
    tl.to({}, { duration: 1.6 })

    // 2) Walk to center aisle and randomly inspect a student's desk
    const rigs = Array.from(seatRigs.values())
    if (rigs.length > 0) {
      const seated = rigs.filter((r) => r.avatarGroup.visible)
      const pool = seated.length > 0 ? seated : rigs
      const picked = pool[Math.floor(Math.random() * pool.length)]
      const inspectZ = Math.min(picked.worldPos.z + 0.55, roomDepth / 2 - 0.5)
      const standX = picked.worldPos.x >= 0
        ? Math.max(0.35, picked.worldPos.x - 0.75)
        : Math.min(-0.35, picked.worldPos.x + 0.75)

      // Walk to aisle entrance -> down center aisle -> beside student's desk
      walkSegment(tl, 0, patrolFrontZ)
      walkSegment(tl, 0, inspectZ)
      walkSegment(tl, standX, inspectZ)

      // Turn toward the student's desk and inspect for ~2.4s
      tl.to(agent.group.rotation, {
        y: Math.atan2(picked.worldPos.x - standX, picked.worldPos.z - inspectZ),
        duration: 0.25,
        ease: 'power1.out',
      })
      tl.to({}, { duration: 2.4 })

      // Return via center aisle to front of room
      walkSegment(tl, 0, inspectZ)
      walkSegment(tl, 0, patrolFrontZ)
      tl.to(agent.group.rotation, { y: 0, duration: 0.28, ease: 'power1.out' })
      tl.to({}, { duration: 1.2 })
    }
  }

  runNextCycle()
}

function playStudentEntranceAnimation(rig: SeatRig, onComplete?: () => void) {
  if (!scene || !doorPivot) {
    rig.avatarGroup.visible = true
    onComplete?.()
    return
  }

  const targetScene = scene
  const pivot = doorPivot
  const rightX = roomWidth / 2
  const frontZ = -roomDepth / 2
  const aisleZ = Math.min(rig.worldPos.z + 0.52, roomDepth / 2 - 0.4)
  const frontWalkZ = frontZ + 3.1

  // Hide seated avatar until walker reaches the chair
  rig.avatarGroup.visible = false

  const walker = buildWalkingCharacter(
    rig.seat.seat_number,
    rig.seat.status || ATTENDANCE_STATUS.PRESENT,
    resolveStudentGender(rig.seat),
  )
  walker.group.position.set(rightX + 0.65, 0, doorWorldZ)
  walker.group.rotation.y = -Math.PI / 2 // Facing into classroom (-X)
  targetScene.add(walker.group)
  walkingAgents.push(walker)

  activeDoorUsers++
  const tl = gsap.timeline({
    onComplete: () => {
      // Remove walker and dispose its geometries/materials
      const idx = walkingAgents.indexOf(walker)
      if (idx !== -1) walkingAgents.splice(idx, 1)
      targetScene.remove(walker.group)
      walker.group.traverse((obj) => {
        if ((obj as THREE.Mesh).geometry) (obj as THREE.Mesh).geometry.dispose()
        const mat = (obj as THREE.Mesh).material
        if (Array.isArray(mat)) mat.forEach((m) => m.dispose())
        else if (mat) mat.dispose()
      })

      // Show seated character with smooth sit-down settle
      rig.avatarGroup.visible = true
      rig.avatarGroup.position.y = 0.22
      rig.avatarGroup.scale.set(1, 0.92, 1)
      gsap.to(rig.avatarGroup.position, { y: 0, duration: 0.32, ease: 'power2.out' })
      gsap.to(rig.avatarGroup.scale, { y: 1, duration: 0.35, ease: 'back.out(1.6)' })

      // Pulse floor ring green
      const ringMat = rig.statusRing.material as THREE.MeshBasicMaterial
      ringMat.color.setHex(rig.seat.status === ATTENDANCE_STATUS.LATE ? 0xf59e0b : 0x10b981)
      gsap.fromTo(ringMat, { opacity: 0.9 }, { opacity: 0.35, duration: 1.2, ease: 'power2.out' })
      onComplete?.()
    },
  })

  // 1) Swing classroom door open inward
  tl.to(pivot.rotation, { y: -Math.PI / 2.15, duration: 0.45, ease: 'power2.out' })

  // 2) Walk through doorway to center aisle entrance
  const distToCenter = Math.hypot(rightX + 0.65, frontWalkZ - doorWorldZ)
  tl.to(walker.group.position, {
    x: 0,
    z: frontWalkZ,
    duration: Math.max(0.9, distToCenter * 0.19),
    ease: 'none',
    onStart: () => {
      walker.group.rotation.y = Math.atan2(-rightX - 0.65, frontWalkZ - doorWorldZ)
    },
  })

  // Close door gently once student has entered
  tl.add(() => {
    activeDoorUsers = Math.max(0, activeDoorUsers - 1)
    if (activeDoorUsers === 0) {
      gsap.to(pivot.rotation, { y: 0, duration: 0.55, ease: 'power2.inOut' })
    }
  }, '-=0.4')

  // 3) Turn and walk down center aisle to student's row
  const aisleDist = Math.abs(aisleZ - frontWalkZ)
  if (aisleDist > 0.15) {
    tl.to(walker.group.rotation, { y: aisleZ >= frontWalkZ ? 0 : Math.PI, duration: 0.18, ease: 'power1.out' })
    tl.to(walker.group.position, {
      z: aisleZ,
      duration: Math.max(0.45, aisleDist * 0.2),
      ease: 'none',
    })
  }

  // 4) Turn into row and walk to own desk
  const sideDist = Math.abs(rig.worldPos.x)
  if (sideDist > 0.1) {
    tl.to(walker.group.rotation, { y: rig.worldPos.x >= 0 ? Math.PI / 2 : -Math.PI / 2, duration: 0.18, ease: 'power1.out' })
    tl.to(walker.group.position, {
      x: rig.worldPos.x,
      duration: Math.max(0.4, sideDist * 0.22),
      ease: 'none',
    })
  }

  // 5) Turn forward to face the blackboard before sitting
  tl.to(walker.group.rotation, { y: Math.PI, duration: 0.2, ease: 'power1.out' })
}

function buildDeskUnit(seat: SeatData, worldPos: THREE.Vector3): SeatRig {
  const group = new THREE.Group()
  group.position.copy(worldPos)

  const woodMat = new THREE.MeshStandardMaterial({ color: 0xd9a872, roughness: 0.55, metalness: 0.05 })
  const darkWoodMat = new THREE.MeshStandardMaterial({ color: 0xb07d4b, roughness: 0.65 })
  const metalMat = new THREE.MeshStandardMaterial({ color: 0x475569, roughness: 0.4, metalness: 0.65 })

  // Desk tabletop (front = -z facing blackboard)
  const tabletop = new THREE.Mesh(new THREE.BoxGeometry(1.12, 0.06, 0.68), woodMat)
  tabletop.position.set(0, 0.74, -0.28)
  tabletop.castShadow = true
  tabletop.receiveShadow = true
  group.add(tabletop)

  // Under-desk book shelf
  const shelf = new THREE.Mesh(new THREE.BoxGeometry(0.98, 0.03, 0.46), darkWoodMat)
  shelf.position.set(0, 0.57, -0.28)
  group.add(shelf)

  // Desk 4 metal legs
  for (const lx of [-0.48, 0.48]) {
    for (const lz of [-0.56, 0.0]) {
      const leg = new THREE.Mesh(new THREE.CylinderGeometry(0.024, 0.024, 0.72, 8), metalMat)
      leg.position.set(lx, 0.36, lz)
      leg.castShadow = true
      group.add(leg)
    }
  }

  // Open notebook on desk
  const book = new THREE.Mesh(
    new THREE.BoxGeometry(0.32, 0.02, 0.22),
    new THREE.MeshStandardMaterial({ color: 0xf8fafc, roughness: 0.9 }),
  )
  book.position.set(0, 0.78, -0.26)
  group.add(book)

  // Chair (behind desk at +z)
  const chairSeat = new THREE.Mesh(new THREE.BoxGeometry(0.48, 0.045, 0.44), darkWoodMat)
  chairSeat.position.set(0, 0.44, 0.32)
  chairSeat.castShadow = true
  chairSeat.receiveShadow = true
  group.add(chairSeat)

  const chairBack = new THREE.Mesh(new THREE.BoxGeometry(0.46, 0.34, 0.045), darkWoodMat)
  chairBack.position.set(0, 0.72, 0.52)
  chairBack.castShadow = true
  group.add(chairBack)

  for (const cx of [-0.2, 0.2]) {
    for (const cz of [0.14, 0.5]) {
      const cLeg = new THREE.Mesh(new THREE.CylinderGeometry(0.018, 0.018, 0.44, 8), metalMat)
      cLeg.position.set(cx, 0.22, cz)
      group.add(cLeg)
    }
  }

  // Leave tent card (visible only when status === 3)
  const leaveCard = new THREE.Mesh(
    new THREE.ConeGeometry(0.14, 0.18, 3),
    new THREE.MeshStandardMaterial({ color: 0x38bdf8, roughness: 0.4 }),
  )
  leaveCard.position.set(0, 0.87, -0.26)
  leaveCard.visible = seat.status === ATTENDANCE_STATUS.LEAVE
  group.add(leaveCard)

  // Floor status ring
  const ringGeo = new THREE.RingGeometry(0.68, 0.78, 32)
  const ringMat = new THREE.MeshBasicMaterial({
    color: 0x10b981,
    side: THREE.DoubleSide,
    transparent: true,
    opacity: 0.0,
  })
  const statusRing = new THREE.Mesh(ringGeo, ringMat)
  statusRing.rotation.x = -Math.PI / 2
  statusRing.position.set(0, 0.015, 0.04)
  group.add(statusRing)

  // Seated student character (distinct male/female model)
  const avatarGroup = buildStudentCharacter(seat.seat_number, seat.status, resolveStudentGender(seat))
  avatarGroup.position.set(0, 0, 0.22)
  const isSeated = seat.status === ATTENDANCE_STATUS.PRESENT || seat.status === ATTENDANCE_STATUS.LATE
  avatarGroup.visible = isSeated
  group.add(avatarGroup)
  animatedAvatars.push({ group: avatarGroup, phase: seat.seat_number * 0.9, baseY: 0 })

  // Floating nameplate sprite
  const labelCanvas = document.createElement('canvas')
  labelCanvas.width = 340
  labelCanvas.height = 110
  const labelTexture = new THREE.CanvasTexture(labelCanvas)
  labelTexture.colorSpace = THREE.SRGBColorSpace
  const labelMat = new THREE.SpriteMaterial({ map: labelTexture, transparent: true, depthTest: false })
  const labelSprite = new THREE.Sprite(labelMat)
  labelSprite.position.set(0, 1.88, 0.08)
  labelSprite.scale.set(1.45, 0.47, 1)
  labelSprite.renderOrder = 10
  group.add(labelSprite)

  // Invisible raycast hit volume covering desk + student
  const hitMesh = new THREE.Mesh(
    new THREE.BoxGeometry(1.3, 1.9, 1.35),
    new THREE.MeshBasicMaterial({ visible: false }),
  )
  hitMesh.position.set(0, 0.95, 0.02)
  hitMesh.userData = { courseMemberId: seat.course_member_id }
  group.add(hitMesh)
  hitMeshes.push(hitMesh)

  const rig: SeatRig = {
    seat,
    group,
    worldPos,
    hitMesh,
    avatarGroup,
    leaveCard,
    statusRing,
    labelSprite,
    labelCanvas,
    labelTexture,
    lastStatus: seat.status,
    lastSelected: false,
    avatarImg: null,
  }

  // Load avatar image asynchronously for nameplate
  if (seat.avatar) {
    const img = new Image()
    img.crossOrigin = 'anonymous'
    img.onload = () => {
      rig.avatarImg = img
      drawSeatLabel(rig)
    }
    img.src = seat.avatar
  }

  updateSeatVisuals(rig, false)
  return rig
}

function updateSeatVisuals(rig: SeatRig, animateTransition: boolean) {
  const seat = rig.seat
  const isSeated = seat.status === ATTENDANCE_STATUS.PRESENT || seat.status === ATTENDANCE_STATUS.LATE
  const wasSeated = rig.lastStatus === ATTENDANCE_STATUS.PRESENT || rig.lastStatus === ATTENDANCE_STATUS.LATE
  const isMe = props.authMemberId !== null && seat.course_member_id === props.authMemberId
  const isSelected = props.selectedMemberId === seat.course_member_id || hoveredMemberId === seat.course_member_id
  const arrivingNow = isArriving(seat, props.serverTimeMs)

  rig.leaveCard.visible = seat.status === ATTENDANCE_STATUS.LEAVE

  // Update avatar visibility & animate check-in entrance
  if (isSeated && (!wasSeated || (animateTransition && arrivingNow))) {
    playStudentEntranceAnimation(rig)
  } else {
    rig.avatarGroup.visible = isSeated
    if (isSeated) {
      rig.avatarGroup.scale.set(1, 1, 1)
    }
  }

  // Update floor highlight ring
  const ringMat = rig.statusRing.material as THREE.MeshBasicMaterial
  if (isSelected) {
    ringMat.color.setHex(0x41efff)
    ringMat.opacity = 0.85
  } else if (isMe) {
    ringMat.color.setHex(0x615dfa)
    ringMat.opacity = 0.7
  } else if (arrivingNow) {
    ringMat.color.setHex(0x34d399)
    ringMat.opacity = 0.65
  } else if (seat.status === ATTENDANCE_STATUS.PRESENT) {
    ringMat.color.setHex(0x10b981)
    ringMat.opacity = 0.25
  } else if (seat.status === ATTENDANCE_STATUS.LATE) {
    ringMat.color.setHex(0xf59e0b)
    ringMat.opacity = 0.28
  } else {
    ringMat.opacity = 0.0
  }

  rig.lastStatus = seat.status
  rig.lastSelected = isSelected
  drawSeatLabel(rig)
}

// ─── Scene Construction ───────────────────────────────
function buildClassroomRoom(targetScene: THREE.Scene) {
  const cols = Math.max(2, props.cols || 4)
  const rows = Math.max(2, props.rows || 4)
  const colSpacing = 1.65
  const rowSpacing = 1.75
  const aisleWidth = 1.2

  const gridW = (cols - 1) * colSpacing + aisleWidth
  const gridD = (rows - 1) * rowSpacing
  roomWidth = Math.max(11, gridW + 5.2)
  roomDepth = Math.max(12, gridD + 7.2)
  const wallH = 4.4

  // Floor
  const floorTex = createWoodFloorTexture()
  const floor = new THREE.Mesh(
    new THREE.PlaneGeometry(roomWidth, roomDepth),
    new THREE.MeshStandardMaterial({ map: floorTex, roughness: 0.68, metalness: 0.04 }),
  )
  floor.rotation.x = -Math.PI / 2
  floor.receiveShadow = true
  targetScene.add(floor)

  // Walls (warm cream plaster — cutaway diorama: open back wall + single-sided right wall so 360° orbit never blocks view)
  const wallMat = new THREE.MeshStandardMaterial({ color: 0xf4f1ea, roughness: 0.88 })
  const cutawayWallMat = new THREE.MeshStandardMaterial({ color: 0xf4f1ea, roughness: 0.88, side: THREE.FrontSide })
  const trimMat = new THREE.MeshStandardMaterial({ color: 0x8b5e34, roughness: 0.6 })

  const frontZ = -roomDepth / 2
  const backZ = roomDepth / 2
  const leftX = -roomWidth / 2
  const rightX = roomWidth / 2

  // Front wall (behind blackboard)
  const frontWall = new THREE.Mesh(new THREE.BoxGeometry(roomWidth, wallH, 0.2), wallMat)
  frontWall.position.set(0, wallH / 2, frontZ)
  frontWall.receiveShadow = true
  targetScene.add(frontWall)

  // Low baseboard trim along back edge (open back wall for unobstructed viewing)
  const backBaseboard = new THREE.Mesh(new THREE.BoxGeometry(roomWidth, 0.14, 0.14), trimMat)
  backBaseboard.position.set(0, 0.07, backZ)
  targetScene.add(backBaseboard)

  // Left wall (window side)
  const leftWall = new THREE.Mesh(new THREE.BoxGeometry(0.2, wallH, roomDepth), wallMat)
  leftWall.position.set(leftX, wallH / 2, 0)
  leftWall.receiveShadow = true
  targetScene.add(leftWall)

  // Right wall (single-sided inward-facing plane so orbiting from the right sees right through it)
  const rightWall = new THREE.Mesh(new THREE.PlaneGeometry(roomDepth, wallH), cutawayWallMat)
  rightWall.rotation.y = -Math.PI / 2
  rightWall.position.set(rightX, wallH / 2, 0)
  rightWall.receiveShadow = true
  targetScene.add(rightWall)

  // Sunlit windows along left wall
  const windowMat = new THREE.MeshBasicMaterial({ color: 0xcbeafe })
  const winCount = Math.max(2, Math.floor((roomDepth - 3) / 3.4))
  for (let i = 0; i < winCount; i++) {
    const wz = frontZ + 2.8 + i * ((roomDepth - 5.2) / Math.max(1, winCount - 1))
    const frame = new THREE.Mesh(new THREE.BoxGeometry(0.12, 2.0, 2.1), trimMat)
    frame.position.set(leftX + 0.12, 2.35, wz)
    targetScene.add(frame)

    const glass = new THREE.Mesh(new THREE.PlaneGeometry(1.9, 1.8), windowMat)
    glass.rotation.y = Math.PI / 2
    glass.position.set(leftX + 0.19, 2.35, wz)
    targetScene.add(glass)
  }

  // Hinged Classroom Door on right wall near front (swings inward when students walk in)
  doorWorldZ = frontZ + 2.0
  const doorFrameTop = new THREE.Mesh(new THREE.BoxGeometry(0.18, 0.12, 1.28), trimMat)
  doorFrameTop.position.set(rightX - 0.12, 2.42, doorWorldZ)
  targetScene.add(doorFrameTop)

  for (const dz of [-0.58, 0.58]) {
    const post = new THREE.Mesh(new THREE.BoxGeometry(0.16, 2.44, 0.1), trimMat)
    post.position.set(rightX - 0.12, 1.22, doorWorldZ + dz)
    targetScene.add(post)
  }

  // Hinge pivot at front edge of door opening (doorWorldZ - 0.54)
  doorPivot = new THREE.Group()
  doorPivot.position.set(rightX - 0.14, 0, doorWorldZ - 0.54)

  const doorPanel = new THREE.Mesh(
    new THREE.BoxGeometry(0.08, 2.34, 1.08),
    new THREE.MeshStandardMaterial({ color: 0x9c6644, roughness: 0.55 }),
  )
  doorPanel.position.set(0, 1.17, 0.54)
  doorPanel.castShadow = true
  doorPivot.add(doorPanel)

  const doorWindow = new THREE.Mesh(
    new THREE.BoxGeometry(0.09, 0.72, 0.52),
    new THREE.MeshStandardMaterial({ color: 0xbae6fd, roughness: 0.2, metalness: 0.1 }),
  )
  doorWindow.position.set(0, 1.65, 0.54)
  doorPivot.add(doorWindow)

  const doorHandle = new THREE.Mesh(
    new THREE.SphereGeometry(0.055, 10, 10),
    new THREE.MeshStandardMaterial({ color: 0xfbbf24, metalness: 0.85, roughness: 0.2 }),
  )
  doorHandle.position.set(-0.07, 1.1, 0.92)
  doorPivot.add(doorHandle)

  targetScene.add(doorPivot)

  // Live Blackboard on front wall
  const boardW = Math.min(roomWidth - 2.6, 7.6)
  const boardH = 2.35
  const boardFrame = new THREE.Mesh(new THREE.BoxGeometry(boardW + 0.24, boardH + 0.24, 0.14), trimMat)
  boardFrame.position.set(0, 2.3, frontZ + 0.14)
  boardFrame.castShadow = true
  targetScene.add(boardFrame)

  blackboardCanvas = document.createElement('canvas')
  blackboardCanvas.width = 1024
  blackboardCanvas.height = 360
  blackboardTexture = new THREE.CanvasTexture(blackboardCanvas)
  blackboardTexture.colorSpace = THREE.SRGBColorSpace
  drawBlackboard()

  const boardFace = new THREE.Mesh(
    new THREE.PlaneGeometry(boardW, boardH),
    new THREE.MeshStandardMaterial({ map: blackboardTexture, roughness: 0.75 }),
  )
  boardFace.position.set(0, 2.3, frontZ + 0.22)
  targetScene.add(boardFace)

  // Teacher's podium / desk at front
  const teacherDesk = new THREE.Group()
  teacherDesk.position.set(-1.6, 0, frontZ + 2.15)
  const tTop = new THREE.Mesh(
    new THREE.BoxGeometry(1.7, 0.08, 0.82),
    new THREE.MeshStandardMaterial({ color: 0x7c4d2b, roughness: 0.5 }),
  )
  tTop.position.y = 0.84
  tTop.castShadow = true
  tTop.receiveShadow = true
  teacherDesk.add(tTop)

  const tFront = new THREE.Mesh(
    new THREE.BoxGeometry(1.56, 0.8, 0.7),
    new THREE.MeshStandardMaterial({ color: 0x9c6644, roughness: 0.65 }),
  )
  tFront.position.y = 0.4
  tFront.castShadow = true
  teacherDesk.add(tFront)

  // Teacher laptop
  const laptopBase = new THREE.Mesh(
    new THREE.BoxGeometry(0.42, 0.02, 0.28),
    new THREE.MeshStandardMaterial({ color: 0x334155, metalness: 0.6, roughness: 0.3 }),
  )
  laptopBase.position.set(0.25, 0.89, 0)
  teacherDesk.add(laptopBase)

  const laptopScreen = new THREE.Mesh(
    new THREE.BoxGeometry(0.42, 0.28, 0.02),
    new THREE.MeshStandardMaterial({ color: 0x0f172a, emissive: 0x1e3a8a, emissiveIntensity: 0.35 }),
  )
  laptopScreen.position.set(0.25, 1.02, 0.13)
  laptopScreen.rotation.x = -0.22
  teacherDesk.add(laptopScreen)

  targetScene.add(teacherDesk)

  // Animated walking teacher pacing front of room & randomly inspecting student desks
  teacherAgent = buildTeacherCharacter()
  teacherAgent.group.position.set(0, 0, frontZ + 2.95)
  teacherAgent.group.rotation.y = 0 // Face students (+Z)
  targetScene.add(teacherAgent.group)
  walkingAgents.push(teacherAgent)

  // Place student desks with center aisle
  const halfCols = Math.ceil(cols / 2)
  const startZ = frontZ + 4.25
  const totalSpanX = (cols - 1) * colSpacing + aisleWidth
  const startX = -totalSpanX / 2

  props.seats.forEach((seat, idx) => {
    const r = Math.floor(idx / cols)
    const c = idx % cols
    const aisleShift = c >= halfCols ? aisleWidth : 0
    const x = startX + c * colSpacing + aisleShift
    const z = startZ + r * rowSpacing
    const rig = buildDeskUnit(seat, new THREE.Vector3(x, 0, z))
    seatRigs.set(seat.course_member_id, rig)
    targetScene.add(rig.group)
  })
}

// ─── Camera Presets ───────────────────────────────────
function moveCameraTo(preset: 'overview' | 'teacher' | 'back' | 'top' | 'my-seat', instant = false) {
  if (!camera || !controls) return
  activeCamera.value = preset

  let targetPos = new THREE.Vector3(roomWidth * 0.42, 6.2, roomDepth * 0.56)
  let lookAt = new THREE.Vector3(0, 1.1, -0.6)

  if (preset === 'teacher') {
    targetPos = new THREE.Vector3(0, 2.3, -roomDepth / 2 + 1.8)
    lookAt = new THREE.Vector3(0, 1.0, roomDepth * 0.18)
  } else if (preset === 'back') {
    targetPos = new THREE.Vector3(0, 2.7, roomDepth / 2 - 1.1)
    lookAt = new THREE.Vector3(0, 1.8, -roomDepth / 2)
  } else if (preset === 'top') {
    targetPos = new THREE.Vector3(0, Math.max(11, roomDepth * 0.92), 1.2)
    lookAt = new THREE.Vector3(0, 0, 0)
  } else if (preset === 'my-seat' && mySeat.value) {
    const rig = seatRigs.get(mySeat.value.course_member_id)
    if (rig) {
      targetPos = new THREE.Vector3(rig.worldPos.x + 1.8, 2.5, rig.worldPos.z + 2.4)
      lookAt = new THREE.Vector3(rig.worldPos.x, 1.1, rig.worldPos.z)
    }
  }

  if (instant) {
    camera.position.copy(targetPos)
    controls.target.copy(lookAt)
    controls.update()
  } else {
    gsap.to(camera.position, { x: targetPos.x, y: targetPos.y, z: targetPos.z, duration: 0.9, ease: 'power2.inOut' })
    gsap.to(controls.target, {
      x: lookAt.x,
      y: lookAt.y,
      z: lookAt.z,
      duration: 0.9,
      ease: 'power2.inOut',
      onUpdate: () => controls?.update(),
    })
  }
}

// ─── Pointer Interaction (Raycaster) ──────────────────
function updatePointer(event: PointerEvent) {
  if (!renderer) return
  const rect = renderer.domElement.getBoundingClientRect()
  pointer.x = ((event.clientX - rect.left) / rect.width) * 2 - 1
  pointer.y = -((event.clientY - rect.top) / rect.height) * 2 + 1
}

function handlePointerMove(event: PointerEvent) {
  if (!camera || !renderer) return
  updatePointer(event)
  raycaster.setFromCamera(pointer, camera)
  const hits = raycaster.intersectObjects(hitMeshes, false)
  const hitId = hits.length > 0 ? (hits[0].object.userData.courseMemberId as number) : null

  if (hitId !== hoveredMemberId) {
    const prevId = hoveredMemberId
    hoveredMemberId = hitId
    hoveredSeat.value = hitId ? seatRigs.get(hitId)?.seat ?? null : null
    renderer.domElement.style.cursor = hitId ? 'pointer' : 'grab'
    if (prevId && seatRigs.has(prevId)) updateSeatVisuals(seatRigs.get(prevId)!, false)
    if (hitId && seatRigs.has(hitId)) updateSeatVisuals(seatRigs.get(hitId)!, false)
  }
}

let pointerDownPos = { x: 0, y: 0 }
function handlePointerDown(event: PointerEvent) {
  pointerDownPos = { x: event.clientX, y: event.clientY }
}

function handlePointerUp(event: PointerEvent) {
  if (!camera || !renderer) return
  const dist = Math.hypot(event.clientX - pointerDownPos.x, event.clientY - pointerDownPos.y)
  if (dist > 6) return // Dragged OrbitControls, not a click

  updatePointer(event)
  raycaster.setFromCamera(pointer, camera)
  const hits = raycaster.intersectObjects(hitMeshes, false)
  if (hits.length > 0) {
    const memberId = hits[0].object.userData.courseMemberId as number
    emit('select', memberId)
  }
}

// ─── Init & Cleanup ───────────────────────────────────
function initScene() {
  const host = canvasHostRef.value
  if (!host) return

  // Check WebGL availability
  try {
    const testCanvas = document.createElement('canvas')
    const gl = testCanvas.getContext('webgl2') || testCanvas.getContext('webgl')
    if (!gl) {
      webglError.value = true
      emit('webgl-unavailable')
      return
    }
  } catch {
    webglError.value = true
    emit('webgl-unavailable')
    return
  }

  scene = new THREE.Scene()
  scene.background = new THREE.Color(0x0f172a)
  scene.fog = new THREE.Fog(0x0f172a, 20, 42)

  const width = host.clientWidth || 800
  const height = host.clientHeight || 520

  camera = new THREE.PerspectiveCamera(46, width / height, 0.1, 100)
  renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' })
  renderer.setSize(width, height)
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2))
  renderer.shadowMap.enabled = true
  renderer.shadowMap.type = THREE.PCFSoftShadowMap
  renderer.toneMapping = THREE.ACESFilmicToneMapping
  renderer.toneMappingExposure = 1.08

  host.innerHTML = ''
  host.appendChild(renderer.domElement)

  // Lighting: bright classroom ambient + warm sunlight from left windows + ceiling fill
  const hemi = new THREE.HemisphereLight(0xf8fafc, 0x94a3b8, 0.95)
  hemi.position.set(0, 10, 0)
  scene.add(hemi)

  const sun = new THREE.DirectionalLight(0xfff4d6, 1.35)
  sun.position.set(-9, 11, 4)
  sun.castShadow = true
  sun.shadow.mapSize.width = 1024
  sun.shadow.mapSize.height = 1024
  sun.shadow.camera.near = 1
  sun.shadow.camera.far = 35
  sun.shadow.camera.left = -12
  sun.shadow.camera.right = 12
  sun.shadow.camera.top = 12
  sun.shadow.camera.bottom = -12
  sun.shadow.bias = -0.0005
  scene.add(sun)

  const fillLight = new THREE.PointLight(0xe0f2fe, 0.45, 22)
  fillLight.position.set(3, 3.8, 1)
  scene.add(fillLight)

  // Build room + desks + avatars
  buildClassroomRoom(scene)
  startTeacherPatrol()

  // OrbitControls
  controls = new OrbitControls(camera, renderer.domElement)
  controls.enableDamping = true
  controls.dampingFactor = 0.08
  controls.maxPolarAngle = Math.PI / 2 - 0.06
  controls.minPolarAngle = 0.16
  controls.minDistance = 3.2
  controls.maxDistance = 24
  moveCameraTo('overview', true)

  // Pointer events
  renderer.domElement.addEventListener('pointermove', handlePointerMove)
  renderer.domElement.addEventListener('pointerdown', handlePointerDown)
  renderer.domElement.addEventListener('pointerup', handlePointerUp)

  // Responsive resize
  resizeObserver = new ResizeObserver(() => {
    if (!renderer || !camera || !canvasHostRef.value) return
    const w = canvasHostRef.value.clientWidth
    const h = canvasHostRef.value.clientHeight
    if (w > 0 && h > 0) {
      camera.aspect = w / h
      camera.updateProjectionMatrix()
      renderer.setSize(w, h)
    }
  })
  resizeObserver.observe(host)

  // Render loop with subtle student breathing + natural walking gait
  const clock = new THREE.Clock()
  const animate = () => {
    rafId = requestAnimationFrame(animate)
    const delta = clock.getDelta()
    const elapsed = clock.elapsedTime
    for (const item of animatedAvatars) {
      if (item.group.visible && item.group.scale.y >= 0.99) {
        item.group.position.y = item.baseY + Math.sin(elapsed * 2.1 + item.phase) * 0.012
      }
    }
    for (const w of walkingAgents) {
      if (w.isWalking) {
        w.phase += delta * 10.5
        const swing = Math.sin(w.phase) * 0.55
        w.leftLeg.rotation.x = swing
        w.rightLeg.rotation.x = -swing
        w.leftArm.rotation.x = -swing * 0.7
        w.rightArm.rotation.x = swing * 0.7
        w.group.position.y = Math.abs(Math.sin(w.phase)) * 0.055
      } else {
        // Smoothly return limbs to relaxed standing pose
        w.leftLeg.rotation.x *= 0.85
        w.rightLeg.rotation.x *= 0.85
        w.leftArm.rotation.x *= 0.85
        w.rightArm.rotation.x *= 0.85
        w.group.position.y *= 0.85
      }
    }
    controls?.update()
    if (renderer && scene && camera) {
      renderer.render(scene, camera)
    }
  }
  animate()
}

function disposeScene() {
  teacherTimeline?.kill()
  teacherTimeline = null
  teacherAgent = null
  if (rafId !== null) {
    cancelAnimationFrame(rafId)
    rafId = null
  }
  resizeObserver?.disconnect()
  resizeObserver = null

  if (renderer) {
    renderer.domElement.removeEventListener('pointermove', handlePointerMove)
    renderer.domElement.removeEventListener('pointerdown', handlePointerDown)
    renderer.domElement.removeEventListener('pointerup', handlePointerUp)
  }

  controls?.dispose()
  controls = null

  scene?.traverse((obj) => {
    if ((obj as THREE.Mesh).geometry) {
      (obj as THREE.Mesh).geometry.dispose()
    }
    const mat = (obj as THREE.Mesh).material
    if (Array.isArray(mat)) {
      mat.forEach((m) => m.dispose())
    } else if (mat) {
      mat.dispose()
    }
  })

  blackboardTexture?.dispose()
  blackboardTexture = null
  blackboardCanvas = null

  seatRigs.forEach((rig) => rig.labelTexture.dispose())
  seatRigs.clear()
  hitMeshes.length = 0
  animatedAvatars.length = 0
  walkingAgents.length = 0
  doorPivot = null
  activeDoorUsers = 0

  renderer?.dispose()
  renderer = null
  scene = null
  camera = null
}

// ─── Reactive Sync ────────────────────────────────────
watch(
  () => [props.title, props.subtitle, props.clock?.label, props.clock?.value, summary.value.present, summary.value.late, summary.value.leave],
  () => drawBlackboard(),
)

watch(
  () => props.seats,
  (nextSeats) => {
    if (!scene) return
    // If seat count changed (rare), rebuild cleanly
    if (nextSeats.length !== seatRigs.size) {
      disposeScene()
      initScene()
      return
    }
    for (const s of nextSeats) {
      const rig = seatRigs.get(s.course_member_id)
      if (rig) {
        rig.seat = s
        updateSeatVisuals(rig, true)
      }
    }
    drawBlackboard()
  },
  { deep: true },
)

watch(
  () => props.selectedMemberId,
  () => {
    seatRigs.forEach((rig) => updateSeatVisuals(rig, false))
  },
)

onMounted(() => {
  window.addEventListener('keydown', handleKeydown)
  initScene()
})

onUnmounted(() => {
  window.removeEventListener('keydown', handleKeydown)
  if (typeof document !== 'undefined') {
    document.body.style.overflow = ''
  }
  disposeScene()
})
</script>

<template>
  <div
    ref="containerRef"
    :class="
      isFullscreen
        ? 'fixed inset-0 z-50 flex flex-col w-screen h-screen bg-slate-950'
        : 'relative w-full overflow-hidden rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-900 shadow-lg'
    "
  >
    <!-- 3D WebGL Viewport -->
    <div
      ref="canvasHostRef"
      :class="
        isFullscreen
          ? 'flex-1 h-full w-full select-none'
          : 'h-[460px] sm:h-[540px] lg:h-[600px] w-full select-none'
      "
      aria-label="ห้องเรียนเช็คชื่อสามมิติ"
    />

    <!-- Top-left Camera Preset Controls -->
    <div class="pointer-events-auto absolute top-3 left-3 z-10 flex flex-wrap items-center gap-1.5 rounded-xl bg-slate-900/75 p-1.5 backdrop-blur-md border border-white/10">
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors"
        :class="activeCamera === 'overview' ? 'bg-vikinger-purple text-white shadow' : 'text-slate-200 hover:bg-white/10'"
        @click="moveCameraTo('overview')"
      >
        <Icon icon="mdi:cube-outline" class="h-3.5 w-3.5" />
        <span>มุมห้องรวม</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors"
        :class="activeCamera === 'teacher' ? 'bg-vikinger-purple text-white shadow' : 'text-slate-200 hover:bg-white/10'"
        @click="moveCameraTo('teacher')"
      >
        <Icon icon="mdi:account-tie" class="h-3.5 w-3.5" />
        <span>มุมครู</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors"
        :class="activeCamera === 'back' ? 'bg-vikinger-purple text-white shadow' : 'text-slate-200 hover:bg-white/10'"
        @click="moveCameraTo('back')"
      >
        <Icon icon="mdi:blackboard" class="h-3.5 w-3.5" />
        <span>มุมหลังห้อง</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors"
        :class="activeCamera === 'top' ? 'bg-vikinger-purple text-white shadow' : 'text-slate-200 hover:bg-white/10'"
        @click="moveCameraTo('top')"
      >
        <Icon icon="mdi:arrow-down-bold-box-outline" class="h-3.5 w-3.5" />
        <span>มุมบน</span>
      </button>
      <button
        v-if="!isCourseAdmin && mySeat"
        type="button"
        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-xs font-semibold transition-colors"
        :class="activeCamera === 'my-seat' ? 'bg-vikinger-cyan text-slate-900 shadow' : 'text-cyan-300 hover:bg-white/10'"
        @click="moveCameraTo('my-seat')"
      >
        <Icon icon="mdi:crosshairs-gps" class="h-3.5 w-3.5" />
        <span>โต๊ะของฉัน</span>
      </button>
      <button
        type="button"
        class="inline-flex items-center gap-1 rounded-lg bg-slate-700/90 px-2.5 py-1.5 text-xs font-semibold text-white shadow transition-colors hover:bg-slate-600"
        :title="isFullscreen ? 'ออกจากโหมดเต็มหน้าจอ (Esc)' : 'ขยายเต็มหน้าจอ'"
        :aria-label="isFullscreen ? 'ออกจากโหมดเต็มหน้าจอ' : 'ขยายเต็มหน้าจอ'"
        @click="toggleFullscreen"
      >
        <Icon :icon="isFullscreen ? 'mdi:fullscreen-exit' : 'mdi:fullscreen'" class="h-4 w-4" />
        <span>{{ isFullscreen ? 'ย่อหน้าจอ' : 'เต็มหน้าจอ' }}</span>
      </button>
    </div>

    <!-- Top-right Hovered Seat / Hint Pill -->
    <div class="pointer-events-none absolute top-3 right-3 z-10 hidden sm:flex items-center gap-2 rounded-xl bg-slate-900/75 px-3 py-1.5 text-xs text-slate-200 backdrop-blur-md border border-white/10">
      <template v-if="hoveredSeat">
        <span class="font-bold text-vikinger-cyan">#{{ hoveredSeat.seat_number }}</span>
        <span class="max-w-[160px] truncate font-medium">{{ hoveredSeat.name }}</span>
        <span v-if="isCourseAdmin" class="text-[11px] text-slate-400">(คลิกเพื่อแก้สถานะ)</span>
      </template>
      <template v-else>
        <Icon icon="mdi:gesture-swipe" class="h-4 w-4 text-vikinger-cyan" />
        <span>ลากเพื่อหมุน • เลื่อนเพื่อซูม • คลิกที่โต๊ะ</span>
      </template>
    </div>

    <!-- Bottom-center Student Check-in CTA (when eligible) -->
    <div
      v-if="!isCourseAdmin && mySeat && doorState"
      class="pointer-events-auto absolute bottom-4 left-1/2 -translate-x-1/2 z-10 flex items-center gap-2"
    >
      <button
        v-if="doorState.canCheckIn"
        type="button"
        :disabled="checkingIn"
        class="min-h-[44px] inline-flex items-center gap-2 rounded-full px-5 py-2.5 text-sm font-bold text-white shadow-xl transition-all hover:scale-105 disabled:opacity-60"
        :class="doorState.willBeLate ? 'bg-gradient-to-r from-amber-500 to-orange-500' : 'bg-gradient-to-r from-emerald-500 to-teal-500'"
        @click="emit('door-click')"
      >
        <CommonLoadingRing v-if="checkingIn" tone="current" class="h-4 w-4" />
        <Icon v-else icon="mdi:door-open" class="h-5 w-5" />
        <span>{{ doorState.willBeLate ? 'รายงานตัวเข้าห้อง (สาย)' : 'รายงานตัวเข้าห้องเรียน' }}</span>
      </button>
      <div
        v-else-if="doorState.reason === 'already-checked-in'"
        class="inline-flex items-center gap-2 rounded-full bg-emerald-950/85 px-4 py-2 text-xs font-semibold text-emerald-300 border border-emerald-500/40 backdrop-blur-md"
      >
        <Icon icon="heroicons:check-circle-20-solid" class="h-4 w-4" />
        <span>คุณนั่งประจำโต๊ะ #{{ mySeat.seat_number }} แล้ว</span>
      </div>
    </div>

    <!-- Bottom-left Legend -->
    <div class="pointer-events-none absolute bottom-3 left-3 z-10 hidden md:flex items-center gap-3 rounded-xl bg-slate-900/70 px-3 py-1.5 text-[11px] font-medium text-slate-200 backdrop-blur-md border border-white/10">
      <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-400" />มา {{ summary.present }}</span>
      <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-400" />สาย {{ summary.late }}</span>
      <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-sky-400" />ลา {{ summary.leave }}</span>
      <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-slate-400" />ขาด {{ summary.absent }}</span>
    </div>
  </div>
</template>
