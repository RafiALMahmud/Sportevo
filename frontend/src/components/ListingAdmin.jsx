import { useState } from 'react'
import api from '../api/client'
import { formError } from '../api/forms'
import { useTranslation } from '../i18n/useTranslation'
import { Alert, Button, Card, Input } from './ui'

export function AddListingForm({ onCreated }) {
  const { t } = useTranslation()
  const empty = { name: '', location: '', phone: '' }
  const [form, setForm] = useState(empty)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const submit = async event => {
    event.preventDefault()
    setBusy(true); setError(''); setMessage('')
    try {
      const { data } = await api.post('/admin/listings', { ...form, phone: form.phone.trim() || null })
      setMessage(data.message); setForm(empty); onCreated?.(data.turf)
    } catch (err) {
      setError(formError(err, 'Could not add the listing.'))
    } finally {
      setBusy(false)
    }
  }
  return <Card>
    <details>
      <summary className="cursor-pointer text-sm font-semibold text-emerald-400">{t('Add a listing')}</summary>
      <p className="mt-2 text-sm text-zinc-400">{t('Add a venue with just its name and location. It appears in search and near-me results; online booking starts after an owner is linked.')}</p>
      <form className="mt-3 grid gap-3 sm:grid-cols-3" onSubmit={submit}>
        <Input label={t('Venue name')} required minLength={2} maxLength={255} disabled={busy} value={form.name} onChange={e => setForm({ ...form, name: e.target.value })} />
        <Input label={t('Location')} required minLength={2} maxLength={255} disabled={busy} value={form.location} onChange={e => setForm({ ...form, location: e.target.value })} />
        <Input label={t('Phone (optional)')} type="tel" maxLength={20} disabled={busy} value={form.phone} onChange={e => setForm({ ...form, phone: e.target.value })} />
        <div className="sm:col-span-3"><Button type="submit" loading={busy}>{t('Add listing')}</Button></div>
      </form>
      {error && <div className="mt-3"><Alert message={error} /></div>}
      {message && <div className="mt-3"><Alert type="success" message={message} /></div>}
    </details>
  </Card>
}

export function LinkOwnerForm({ turf, onLinked }) {
  const { t } = useTranslation()
  const [email, setEmail] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const submit = async event => {
    event.preventDefault()
    setBusy(true); setError('')
    try {
      const { data } = await api.post(`/admin/turfs/${turf.id}/owner`, { owner_email: email.trim() })
      setEmail(''); onLinked?.(data)
    } catch (err) {
      setError(formError(err, 'Could not link the owner.'))
    } finally {
      setBusy(false)
    }
  }
  return <form className="mt-3 flex flex-wrap items-end gap-2" onSubmit={submit}>
    <div className="min-w-[14rem] flex-1"><Input label={t('Owner account email')} type="email" required disabled={busy} value={email} onChange={e => setEmail(e.target.value)} /></div>
    <Button type="submit" variant="secondary" loading={busy}>{t('Link owner')}</Button>
    {error && <p className="w-full text-sm text-rose-300">{error}</p>}
  </form>
}
