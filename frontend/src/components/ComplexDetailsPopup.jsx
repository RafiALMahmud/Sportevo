import { useEffect, useId, useRef, useState } from 'react'
import { createPortal } from 'react-dom'
import api from '../api/client'
import { formError } from '../api/forms'
import { useTranslation } from '../i18n/useTranslation'
import { ComplexDetailsEditor } from './ComplexDetails'
import { Alert } from './ui'

export default function ComplexDetailsPopup({ children }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const [turf, setTurf] = useState(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const [version, setVersion] = useState(0)
  const dialog = useRef(null)
  const trigger = useRef(null)
  const title = useId()
  useEffect(() => {
    if (!open) return
    const node = dialog.current
    const previousOverflow = document.body.style.overflow
    const controller = new AbortController()
    node.showModal(); document.body.style.overflow = 'hidden'
    api.get('/my-turf', { signal: controller.signal }).then(({ data }) => setTurf(data.turf))
      .catch(e => { if (e.code !== 'ERR_CANCELED') setError(formError(e, 'Unable to load complex details.')) })
    return () => { controller.abort(); node.close(); document.body.style.overflow = previousOverflow; trigger.current?.focus({ preventScroll: true }) }
  }, [open])
  const act = async (method, path, body) => {
    setBusy(true); setError(''); setMessage('')
    try {
      const { data } = await api[method](path, body)
      setTurf(data.turf); setVersion(v => v + 1); setMessage(data.message || 'Saved.')
    } catch (e) { setError(formError(e)) }
    finally { setBusy(false) }
  }
  return <>
    <button ref={trigger} type="button" onClick={() => { trigger.current?.focus(); setTurf(null); setError(''); setMessage(''); setOpen(true) }} aria-haspopup="dialog">{children || t('Description & facilities')}</button>
    {open && createPortal(<dialog ref={dialog} className="complex-details-dialog" aria-labelledby={title} onCancel={e => { e.preventDefault(); if (!busy) setOpen(false) }} onClick={e => { if (e.target === e.currentTarget && !busy) setOpen(false) }}>
      <div className="complex-details-dialog-content"><header><h2 id={title}>{t('Description & facilities')}</h2><button type="button" disabled={busy} onClick={() => setOpen(false)}>{t('Close')}</button></header>
        {error && <Alert message={error} />}{message && <Alert type="success" message={message} />}
        {turf ? <ComplexDetailsEditor key={version} turf={turf} busy={busy} onSave={body => act('put', '/my-turf', body)} onRetry={() => act('post', '/my-turf/translate-description', {})} onRefresh={() => act('get', '/my-turf')} /> : !error && <p className="py-8">{t('Loading…')}</p>}
      </div>
    </dialog>, document.body)}
  </>
}
