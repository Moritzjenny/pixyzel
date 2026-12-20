'use strict'
const W = 1000, H = 500
const GRID_FROM = 8 // ab dieser Vergrösserung gibt es Rasterlinien und lässt sich malen
const $ = (id) => document.getElementById(id)
const view = $('view'), ctx = view.getContext('2d')
const palette = $('palette')
const buttons = [...palette.querySelectorAll('button')]
const colors = buttons.map((b) => b.style.backgroundColor)

// Das Raster in Originalgrösse, unsichtbar. Gezeichnet wird nur der sichtbare Ausschnitt.
const board = document.createElement('canvas')
board.width = W
board.height = H
const boardCtx = board.getContext('2d')

let scale = 1, left = 0, top_ = 0 // Bildschirmpixel pro Pixel, Position der linken oberen Ecke
let hover = null // Pixel unter der Maus
let selected = null // Pixel, für den die Palette offen ist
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
    if (scale >= GRID_FROM) drawGrid()
    const marked = selected || hover
    $('coords').textContent = marked ? `${marked.x}, ${marked.y}` : ''
    if (marked) {
      const s = Math.max(scale, 6), off = (scale - s) / 2
      const x = left + marked.x * scale + off, y = top_ + marked.y * scale + off
      ctx.lineWidth = 2
      ctx.strokeStyle = '#fff'
      ctx.strokeRect(x - 2, y - 2, s + 4, s + 4)
      ctx.strokeStyle = '#000'
      ctx.strokeRect(x, y, s, s)
    }
  })
}

// Rasterlinien nur im sichtbaren Ausschnitt
function drawGrid() {
  const x1 = Math.max(0, left), x2 = Math.min(view.clientWidth, left + W * scale)
  const y1 = Math.max(0, top_), y2 = Math.min(view.clientHeight, top_ + H * scale)
  ctx.beginPath()
  for (let i = Math.ceil((x1 - left) / scale); left + i * scale <= x2; i++) {
    const x = Math.round(left + i * scale) + 0.5
    ctx.moveTo(x, y1)
    ctx.lineTo(x, y2)
  }
  for (let i = Math.ceil((y1 - top_) / scale); top_ + i * scale <= y2; i++) {
    const y = Math.round(top_ + i * scale) + 0.5
    ctx.moveTo(x1, y)
    ctx.lineTo(x2, y)
  }
  ctx.lineWidth = 1
  ctx.strokeStyle = 'rgba(128, 128, 128, .45)'
  ctx.stroke()
}

// ---------- Palette ----------
function openPalette(pixel) {
  selected = pixel
  palette.hidden = false
  // Neben dem Pixel, aber immer ganz im Fenster
  const r = view.getBoundingClientRect(), gap = 10
  const x = r.left + view.clientLeft + left + pixel.x * scale
  const y = r.top + view.clientTop + top_ + pixel.y * scale
  const w = palette.offsetWidth, h = palette.offsetHeight
  const right = x + scale + gap
  palette.style.left = `${clamp(right + w <= innerWidth ? right : x - gap - w, 4, innerWidth - w - 4)}px`
  palette.style.top = `${clamp(y + scale / 2 - h / 2, 4, innerHeight - h - 4)}px`
  draw()
}

function closePalette() {
  selected = null
  palette.hidden = true
  draw()
}
addEventListener('keydown', (e) => { if (e.key === 'Escape') closePalette() })

// ---------- Ausschnitt ----------
const fitScale = () => Math.min(view.clientWidth / W, view.clientHeight / H)
const clamp = (v, min, max) => Math.max(min, Math.min(max, v))

// Das Raster bleibt immer sichtbar: kleiner als das Fenster = zentriert, sonst bis zur Mitte verschiebbar
function move(x, y) {
  const vw = view.clientWidth, vh = view.clientHeight
  left = W * scale <= vw ? (vw - W * scale) / 2 : clamp(x, vw / 2 - W * scale, vw / 2)
  top_ = H * scale <= vh ? (vh - H * scale) / 2 : clamp(y, vh / 2 - H * scale, vh / 2)
  closePalette()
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
  return { x: e.clientX - r.left - view.clientLeft, y: e.clientY - r.top - view.clientTop }
}

function pixelAt({ x, y }) {
  const px = Math.floor((x - left) / scale), py = Math.floor((y - top_) / scale)
  return px < 0 || py < 0 || px >= W || py >= H ? null : { x: px, y: py }
}

view.addEventListener('pointerdown', (e) => {
  if (e.button !== 0) return
  closePalette()
  view.setPointerCapture(e.pointerId)
  if (pointers.size === 0) moved = false
  else moved = true
  pointers.set(e.pointerId, { ...local(e), start: local(e) })
})

view.addEventListener('pointermove', (e) => {
  const now = local(e)
  if (e.pointerType === 'mouse') {
    hover = pixelAt(now)
    draw()
  }
  const p = pointers.get(e.pointerId)
  if (!p) return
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
  const at = local(e), pixel = pixelAt(at)
  if (!pixel) return
  message = ''
  if (scale < GRID_FROM) zoom(24, at.x, at.y) // aus der Ferne trifft man keinen einzelnen Pixel
  else if (next !== null && !busy && Date.now() >= freeAt) openPalette(pixel)
  update()
})
view.addEventListener('pointerleave', () => {
  hover = null
  draw()
})
view.addEventListener('pointercancel', (e) => pointers.delete(e.pointerId))

view.addEventListener('wheel', (e) => {
  e.preventDefault()
  const { x, y } = local(e)
  const delta = e.deltaMode === 1 ? e.deltaY * 30 : e.deltaY
  zoom(scale * Math.exp(-clamp(delta, -100, 100) * (e.ctrlKey ? 0.01 : 0.003)), x, y)
  hover = pixelAt({ x, y })
  update()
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
    else text = scale < GRID_FROM ? 'Click to zoom in' : 'Click a pixel to paint it'
  }
  if ($('status').textContent !== text) $('status').textContent = text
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
  closePalette()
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
    } else if (res.status !== 429) {
      throw new Error(data.error)
    }
  } catch {
    message = 'That did not work. Please try again.'
  }
  busy = false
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
