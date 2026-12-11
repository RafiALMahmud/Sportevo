import { useEffect, useRef, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import api from '../api/client'
import { useTranslation } from '../i18n/useTranslation'

// Booking notifications open the exact slot. Older ones were saved without ?booking=, but their
// reference (#ID) is the booking id, except for cancellation notices, which reference the request.
function notificationTarget(payload) {
  const url = payload?.url || '/dashboard'
  if (!url.startsWith('/dashboard/turf/schedule') || url.includes('booking=')) return url
  const id = /^#(\d+)$/.exec(payload.reference || '')?.[1]
  return id && !String(payload.title || '').startsWith('Cancellation') ? url + '&booking=' + id : url
}

export default function NotificationBell() {
  const { t, n, locale } = useTranslation()
  const [data, setData] = useState({ unread: 0, items: [] })
  const [open, setOpen] = useState(false)
  const [error, setError] = useState(false)
  const [busy, setBusy] = useState(false)
  const root = useRef(null)
  const button = useRef(null)
  const navigate = useNavigate()
  useEffect(() => {
    const controller = new AbortController()
    const load = async () => {
      if (document.hidden) return
      try { const result = await api.get('/notifications', { signal: controller.signal }); if (!Array.isArray(result.data.items)) throw new Error('Invalid notifications'); setData(result.data); setError(false) }
      catch (e) { if (e.code !== 'ERR_CANCELED') setError(true) }
    }
    load()
    const timer = setInterval(load, 30000)
    document.addEventListener('visibilitychange', load)
    return () => { controller.abort(); clearInterval(timer); document.removeEventListener('visibilitychange', load) }
  }, [open])
  useEffect(() => {
    if (!open) return
    const dismiss = e => { if (!root.current?.contains(e.target)) setOpen(false) }
    const escape = e => { if (e.key === 'Escape') { setOpen(false); button.current?.focus() } }
    document.addEventListener('pointerdown', dismiss); document.addEventListener('keydown', escape)
    return () => { document.removeEventListener('pointerdown', dismiss); document.removeEventListener('keydown', escape) }
  }, [open])
  const read = async item => {
    setBusy(true)
    try {
      await api.post(item ? `/notifications/${item.id}/read` : '/notifications/read')
      setData(old => ({ unread: item ? Math.max(0, old.unread - (item.read_at ? 0 : 1)) : 0,
        items: old.items.map(i => !item || i.id === item.id ? { ...i, read_at: new Date().toISOString() } : i) }))
      if (item) { setOpen(false); navigate(notificationTarget(item.payload)) }
      setError(false)
    } catch { setError(true) }
    finally { setBusy(false) }
  }
  return <div ref={root} className="notification-bell">
    <button ref={button} type="button" className="notification-toggle" aria-label={`${t('Notifications')}${data.unread ? ` (${n(data.unread)})` : ''}`} aria-expanded={open} aria-controls="account-notifications" onClick={() => setOpen(!open)}>
      <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
      {data.unread > 0 && <span className="notification-count">{data.unread > 99 ? '99+' : n(data.unread)}</span>}
    </button>
    {open && <section id="account-notifications" aria-label={t('Notifications')} className="notification-panel">
      <header><h2>{t('Notifications')}</h2><button type="button" disabled={busy || !data.unread} onClick={() => read()}>{t('Mark all as read')}</button></header>
      {error && <p role="alert">{t('Could not update notifications. Please try again.')}</p>}
      {!data.items.length && !error && <p>{t('No notifications yet. New updates will appear here.')}</p>}
      <div className="notification-list">{data.items.map(item => <button type="button" key={item.id} disabled={busy} className={item.read_at ? '' : 'notification-unread'} onClick={() => read(item)}>
        <strong>{t(item.payload.title)}</strong>{item.payload.message && <span>{t(item.payload.message)}</span>}<span>{item.payload.reference}{item.payload.status ? ` · ${t(item.payload.status)}` : ''}</span><time dateTime={item.created_at}>{new Date(item.created_at).toLocaleString(locale, { dateStyle: 'medium', timeStyle: 'short' })}</time>
      </button>)}</div>
      <button type="button" className="notification-close" onClick={() => { setOpen(false); button.current?.focus() }}>{t('Close')}</button>
    </section>}
  </div>
}
