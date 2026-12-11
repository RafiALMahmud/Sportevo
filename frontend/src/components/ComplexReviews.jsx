import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import api from '../api/client'
import { formError } from '../api/forms'
import { useAuth } from '../context/AuthContext'
import { useTranslation } from '../i18n/useTranslation'
import { Alert, Button } from './ui'

function Stars({ value }) {
  return <span className="text-amber-300" aria-label={`${value} / 5`}>{'★'.repeat(value)}<span className="text-zinc-600">{'★'.repeat(5 - value)}</span></span>
}

// Ratings and reviews for any complex. Listing-only venues accept reviews from any signed-in
// customer; bookable complexes only from customers whose booking there has ended.
export default function ComplexReviews({ turfId, reviews = [], onSaved }) {
  const { t, locale } = useTranslation()
  const { user } = useAuth()
  const [status, setStatus] = useState(null)
  const [form, setForm] = useState({ rating: 5, comment: '', booking_id: '' })
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [message, setMessage] = useState('')
  const isCustomer = user?.role === 'user'

  useEffect(() => {
    if (!isCustomer) return
    const controller = new AbortController()
    api.get(`/turfs/${turfId}/review-status`, { signal: controller.signal }).then(({ data }) => {
      setStatus(data)
      setForm({ rating: data.review?.rating || 5, comment: data.review?.comment || '', booking_id: data.review?.booking_id || data.eligible_bookings?.[0]?.id || '' })
    }).catch(() => {})
    return () => controller.abort()
  }, [turfId, isCustomer])

  const submit = async event => {
    event.preventDefault()
    setBusy(true); setError(''); setMessage('')
    try {
      const payload = { rating: Number(form.rating), comment: form.comment.trim() || null, ...(status?.needs_booking ? { booking_id: Number(form.booking_id) } : {}) }
      const { data } = await api.post(`/turfs/${turfId}/reviews`, payload)
      setMessage(data.message)
      setStatus(current => ({ ...current, review: data.review }))
      onSaved?.()
    } catch (err) {
      setError(formError(err, 'Could not save your review.'))
    } finally {
      setBusy(false)
    }
  }

  return <section className="complex-reviews space-y-4" aria-labelledby="reviews-heading">
    <h2 id="reviews-heading" className="text-xl font-semibold text-white">{t('Ratings & reviews')}</h2>
    {!user && <p className="text-sm text-zinc-400"><Link to="/login" className="text-emerald-400 underline">{t('Sign in as a customer')}</Link>{t(' to rate and review this complex.')}</p>}
    {user && !isCustomer && <p className="text-sm text-zinc-500">{t('Reviews are written by customer accounts.')}</p>}
    {isCustomer && status && !status.can_review && <p className="text-sm text-zinc-400">{t('You can review this complex after you play here with a SportEvo booking.')}</p>}
    {isCustomer && status?.can_review && <form className="space-y-3 rounded-2xl border border-zinc-800 p-4" onSubmit={submit}>
      <p className="text-sm font-semibold text-zinc-200">{status.review ? t('Update your review') : t('Write a review')}</p>
      <fieldset className="flex gap-1" disabled={busy}>
        <legend className="sr-only">{t('Rating')}</legend>
        {[1, 2, 3, 4, 5].map(value => <label key={value} className="cursor-pointer text-2xl">
          <input type="radio" name="rating" value={value} className="sr-only" checked={Number(form.rating) === value} onChange={() => setForm({ ...form, rating: value })} />
          <span className={value <= form.rating ? 'text-amber-300' : 'text-zinc-600'} aria-hidden="true">★</span><span className="sr-only">{t('{count} stars', { count: value })}</span>
        </label>)}
      </fieldset>
      {status.needs_booking && status.eligible_bookings.length > 1 && <select aria-label={t('Booking')} className="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100" value={form.booking_id} disabled={busy} onChange={e => setForm({ ...form, booking_id: e.target.value })}>
        {status.eligible_bookings.map(b => <option key={b.id} value={b.id}>{b.field?.name} · {new Date(b.start_time).toLocaleDateString(locale, { timeZone: 'Asia/Dhaka' })}</option>)}
      </select>}
      <textarea aria-label={t('Your review (optional)')} placeholder={t('Your review (optional)')} maxLength={1500} rows={3} disabled={busy} value={form.comment} onChange={e => setForm({ ...form, comment: e.target.value })} className="w-full rounded-xl border border-zinc-700 bg-zinc-950 px-3 py-2 text-sm text-zinc-100" />
      <Button type="submit" loading={busy}>{status.review ? t('Update review') : t('Post review')}</Button>
      {status.review?.is_hidden && <p className="text-xs text-amber-300">{t('Your review is hidden by a moderator.')}</p>}
      {error && <Alert message={error} />}
      {message && <Alert type="success" message={t(message)} />}
    </form>}
    {reviews.length === 0 ? <p className="text-sm text-zinc-500">{t('No reviews yet.')}</p>
      : <ul className="space-y-3">{reviews.map(review => <li key={review.id} className="rounded-2xl border border-zinc-800 p-4">
        <div className="flex flex-wrap items-center gap-2"><Stars value={review.rating} /><span className="text-sm font-semibold text-zinc-200">{review.name}</span>
          {review.verified_booking && <span className="rounded-full border border-emerald-800 px-2 py-0.5 text-[11px] font-semibold text-emerald-300">{t('Verified booking')}</span>}
          <span className="text-xs text-zinc-500">{new Date(review.created_at).toLocaleDateString(locale)}</span></div>
        {review.comment && <p className="mt-2 whitespace-pre-line text-sm text-zinc-300">{review.comment}</p>}
      </li>)}</ul>}
  </section>
}
