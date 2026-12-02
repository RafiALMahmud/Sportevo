import { useId, useState } from 'react'
import { useTranslation } from '../i18n/useTranslation'
import { Button, Card } from './ui'

export const DEFAULT_FACILITIES = ['Parking', 'Changing Room', 'Gallery', 'Washroom', 'Drinking water', 'Floodlights', 'Seating area', 'Cafeteria', 'Prayer room', 'First aid']

export function ComplexDetailsInputs({ form, onChange, disabled = false }) {
  const { t } = useTranslation()
  const id = useId()
  const [custom, setCustom] = useState('')
  const selected = form.facilities || []
  const options = [...new Set([...DEFAULT_FACILITIES, ...selected])]
  const add = () => {
    const label = custom.trim()
    if (!label || selected.some(item => item.toLocaleLowerCase() === label.toLocaleLowerCase()) || selected.length >= 30) return
    onChange({ ...form, facilities: [...selected, label] }); setCustom('')
  }
  const textClass = 'w-full rounded-lg border border-zinc-700 bg-zinc-950/70 p-3 text-zinc-100'
  return <div className="space-y-5 complex-details-inputs">
    <fieldset disabled={disabled} className="space-y-3"><legend className="text-lg font-semibold">{t('Description')}</legend>
      <label className="block" htmlFor={id + '-description'}>{t('Description in Bangla or English (optional)')}</label><textarea id={id + '-description'} rows={5} maxLength={5000} className={textClass} value={form.description || ''} onChange={e => onChange({ ...form, description: e.target.value })} />
      <p className="text-sm text-zinc-400">{t('Write in Bangla or English. Bangla is detected and automatically translated into English. Visitors see the version selected in the navbar language menu.')}</p>
      <p className="text-sm text-zinc-400">{t('Only your public description is sent to the free translation service. The original stays visible if translation is unavailable.')}</p>
    </fieldset>
    <fieldset disabled={disabled} className="space-y-3"><legend className="text-lg font-semibold">{t('Available facilities')}</legend><p className="text-sm text-zinc-400">{t('Select only the facilities your complex actually provides.')}</p>
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">{options.map(label => <label key={label} className="flex min-h-11 items-center gap-2 rounded-lg border border-zinc-700 p-3"><input type="checkbox" checked={selected.includes(label)} onChange={e => onChange({ ...form, facilities: e.target.checked ? [...selected, label] : selected.filter(item => item !== label) })} /><span className="break-words">{t(label)}</span></label>)}</div>
      <label className="block" htmlFor={id + '-facility'}>{t('Custom facility name')}</label><div className="flex flex-wrap gap-3"><input id={id + '-facility'} className={textClass + ' min-w-0 flex-1'} maxLength={80} value={custom} onChange={e => setCustom(e.target.value)} onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); add() } }} /><Button type="button" disabled={!custom.trim() || selected.length >= 30} onClick={add}>{t('+ Add facility')}</Button></div>
      <p className="text-sm text-zinc-400">{t('Custom facility names can be written in Bangla or English. Up to 30 facilities.')}</p>
    </fieldset>
  </div>
}

export function ComplexDetailsEditor({ turf, busy, onSave, onRetry, onRefresh }) {
  const { t } = useTranslation()
  const [form, setForm] = useState(() => ({ description: turf.description_bn || turf.description_en || '', facilities: turf.facilities || [] }))
  const statuses = { queued: 'English translation is queued.', translated: 'English translation is ready.', failed: 'Translation failed. Your Bangla description is saved. You can retry.', not_configured: 'Translation service is not configured yet. Your Bangla description is saved.' }
  return <Card><h2 className="mb-4 text-lg font-semibold">{t('Description & facilities')}</h2><form className="space-y-5" onSubmit={e => { e.preventDefault(); onSave(form) }}><ComplexDetailsInputs form={form} onChange={setForm} disabled={busy} /><Button type="submit" loading={busy}>{t('Save description & facilities')}</Button></form>
    {statuses[turf.description_translation_status] && <p className="mt-4 text-sm" role="status">{t(statuses[turf.description_translation_status])}</p>}
    {turf.description_translation_status === 'queued' && <Button type="button" className="mt-3" variant="secondary" disabled={busy} onClick={onRefresh}>{t('Refresh translation status')}</Button>}
    {['failed', 'not_configured'].includes(turf.description_translation_status) && <Button type="button" className="mt-3" variant="secondary" disabled={busy} onClick={onRetry}>{t('Retry English translation')}</Button>}
  </Card>
}

export default function AboutComplex({ turf }) {
  const { t, language } = useTranslation()
  const preferred = language === 'bn' ? turf.description_bn : turf.description_en
  const text = preferred || turf.description_bn || turf.description_en
  const facilities = turf.facilities || []
  if (!text && !facilities.length) return null
  return <Card><h2 className="mb-3 text-xl font-semibold">{t('About this complex')}</h2>{text && <p lang={preferred ? language : turf.description_bn ? 'bn' : 'en'} className="whitespace-pre-wrap break-words leading-relaxed">{text}</p>}
    {language === 'en' && preferred && turf.description_auto_translate && turf.description_translation_status === 'translated' && <p className="mt-2 text-xs text-zinc-400">{t('Automatically translated from Bangla.')}</p>}
    {language === 'en' && !preferred && turf.description_bn && <p className="mt-2 text-xs text-zinc-400">{t('Showing the original description. English translation is not available yet.')}</p>}
    {facilities.length > 0 && <><h3 className="mb-3 mt-5 font-semibold">{t('Available facilities')}</h3><ul className="flex flex-wrap gap-2">{facilities.map(label => <li key={label} className="max-w-full break-words rounded-lg border border-emerald-800 px-3 py-2">{t(label)}</li>)}</ul></>}
  </Card>
}
