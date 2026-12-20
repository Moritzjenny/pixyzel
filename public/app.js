'use strict'
const W = 2000, H = 1000
const $ = (id) => document.getElementById(id)
const view = $('view'), ctx = view.getContext('2d')
const buttons = [...document.querySelectorAll('#palette button')]
const colors = buttons.map((b) => b.style.backgroundColor)

// Das Raster in Originalgrösse, unsichtbar. Gezeichnet wird nur der sichtbare Ausschnitt.
const board = document.createElement('canvas')
board.width = W
board.height = H
const boardCtx = board.getContext('2d')

let scale = 1, left = 0, top_ = 0 // Bildschirmpixel pro Pixel, Position der linken oberen Ecke
let selected = null
let next = null // Nummer des nächsten Pixels, den wir noch nicht kennen
let freeAt = 0
let busy = false
let message = ''

// ---------- Zeichnen ----------
let queued = false
function draw() {
  if (queued) return
  queued = true
  requestAnimationFrame(() => {
    queued = false
    const dpr = devicePixelRatio || 1
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0)
    ctx.clearRect(0, 0, view.clientWidth, view.clientHeight)
    ctx.imageSmoothingEnabled = scale * dpr < 1
    ctx.drawImage(board, left, top_, W * scale, H * scale)
    if (selected) {
      const s = Math.max(scale, 6), off = (scale - s) / 2
      const x = left + selected.x * scale + off, y = top_ + selected.y * scale + off
      ctx.lineWidth = 2
      ctx.strokeStyle = '#fff'
      ctx.strokeRect(x - 3, y - 3, s + 6, s + 6)
      ctx.strokeStyle = '#000'
      ctx.strokeRect(x - 1, y - 1, s + 2, s + 2)
    }
  })
}

const fitScale = () => Math.min(view.clientWidth / W, view.clientHeight / H)
const clamp = (v, min, max) => Math.max(min, Math.min(max, v))

// Das Raster bleibt immer sichtbar: kleiner als das Fenster = zentriert, sonst bis zur Mitte verschiebbar
function move(x, y) {
  const vw = view.clientWidth, vh = view.clientHeight
  left = W * scale <= vw ? (vw - W * scale) / 2 : clamp(x, vw / 2 - W * scale, vw / 2)
  top_ = H * scale <= vh ? (vh - H * scale) / 2 : clamp(y, vh / 2 - H * scale, vh / 2)
  draw()
}

function zoom(target, cx, cy) {
  const s = clamp(target, fitScale(), 50)
  const x = cx - ((cx - left) / scale) * s, y = cy - ((cy - top_) / scale) * s
  scale = s
  move(x, y)
}

function resize() {
  const wasFit = !view.dataset.ready || scale <= fitScale.last * 1.001
  const dpr = devicePixelRatio || 1
  view.width = Math.round(view.clientWidth * dpr)
  view.height = Math.round(view.clientHeight * dpr)
  fitScale.last = fitScale()
  view.dataset.ready = '1'
  scale = wasFit ? fitScale.last : Math.max(scale, fitScale.last)
  move(left, top_)
}
new ResizeObserver(resize).observe(view)

// ---------- Maus und Finger ----------
const pointers = new Map()
let moved = false

const local = (e) => {
  const r = view.getBoundingClientRect()
  return { x: e.clientX - r.left, y: e.clientY - r.top }
}

view.addEventListener('pointerdown', (e) => {
  if (e.button !== 0) return
  view.setPointerCapture(e.pointerId)
  if (pointers.size === 0) moved = false
  else moved = true
  pointers.set(e.pointerId, { ...local(e), start: local(e) })
})

view.addEventListener('pointermove', (e) => {
  const p = pointers.get(e.pointerId)
  if (!p) return
  const now = local(e)
  if (pointers.size === 2) {
    const other = [...pointers.entries()].find(([id]) => id !== e.pointerId)[1]
    const before = Math.hypot(p.x - other.x, p.y - other.y)
    const after = Math.hypot(now.x - other.x, now.y - other.y)
    move(left + (now.x - p.x) / 2, top_ + (now.y - p.y) / 2)
    if (before > 0) zoom((scale * after) / before, (now.x + other.x) / 2, (now.y + other.y) / 2)
  } else {
    if (!moved && Math.hypot(now.x - p.start.x, now.y - p.start.y) < 6) return
    moved = true
    move(left + now.x - p.x, top_ + now.y - p.y)
  }
  p.x = now.x
  p.y = now.y
})

view.addEventListener('pointerup', (e) => {
  if (!pointers.delete(e.pointerId) || moved) return
  const { x, y } = local(e)
  const px = Math.floor((x - left) / scale), py = Math.floor((y - top_) / scale)
  if (px < 0 || py < 0 || px >= W || py >= H) return
  selected = { x: px, y: py }
  message = ''
  if (scale < 12) zoom(20, x, y) // aus der Ferne trifft man keinen einzelnen Pixel
  draw()
  update()
})
view.addEventListener('pointercancel', (e) => pointers.delete(e.pointerId))

view.addEventListener('wheel', (e) => {
  e.preventDefault()
  const { x, y } = local(e)
  const delta = e.deltaMode === 1 ? e.deltaY * 30 : e.deltaY
  zoom(scale * Math.exp(-clamp(delta, -100, 100) * (e.ctrlKey ? 0.01 : 0.003)), x, y)
}, { passive: false })

// ---------- Anzeige ----------
function setWait(seconds) {
  freeAt = Date.now() + seconds * 1000
}

function showCount(count) {
  const text = count.toLocaleString('en-US')
  $('count').textContent = text
  document.title = `${text} pixels – Pixyzel`
}

function update() {
  const wait = Math.ceil((freeAt - Date.now()) / 1000)
  let text = message
  if (!text) {
    if (next === null) text = 'Loading…'
    else if (wait > 0) text = `Next pixel in ${Math.floor(wait / 60)}:${String(wait % 60).padStart(2, '0')}`
    else if (selected) text = `${selected.x}, ${selected.y}: pick a color to paint it`
    else text = 'One pixel every 5 minutes. Click a pixel.'
  }
  if ($('status').textContent !== text) $('status').textContent = text
  const disabled = busy || next === null || wait > 0 || !selected
  for (const b of buttons) b.disabled = disabled
}
setInterval(update, 500)

// ---------- Server ----------
function paint(x, y, color) {
  boardCtx.fillStyle = colors[color]
  boardCtx.fillRect(x, y, 1, 1)
  draw()
}

async function place(color) {
  const { x, y } = selected
  busy = true
  message = ''
  update()
  try {
    const res = await fetch('/pixel.php', { method: 'POST', body: new URLSearchParams({ x, y, color }) })
    const data = await res.json()
    if (data.wait) setWait(data.wait)
    if (res.ok) {
      paint(x, y, color)
      showCount(data.count)
      selected = null
    } else if (res.status !== 429) {
      throw new Error(data.error)
    }
  } catch {
    message = 'That did not work. Please try again.'
  }
  busy = false
  draw()
  update()
}
for (const b of buttons) b.addEventListener('click', () => place(Number(b.dataset.color)))

async function load() {
  const res = await fetch('/canvas.php')
  if (!res.ok) throw new Error('canvas')
  const img = await createImageBitmap(await res.blob())
  boardCtx.drawImage(img, 0, 0)
  next = Number(res.headers.get('X-Pixel-Count'))
  draw()
}

async function poll() {
  try {
    if (next === null) await load()
    if (!document.hidden) {
      const res = await fetch(`/pixel.php?since=${next}`)
      if (!res.ok) throw new Error('poll')
      const data = await res.json()
      for (const p of data.pixels) {
        const pos = Math.floor(p / 16)
        paint(pos % W, Math.floor(pos / W), p % 16)
      }
      next += data.pixels.length
      setWait(data.wait)
      showCount(data.count)
    }
  } catch {
    // Verbindung weg: beim nächsten Mal wieder versuchen
  }
  update()
  setTimeout(poll, 5000)
}
poll()
