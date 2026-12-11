import { useEffect, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router-dom'
import api from '../api/client'
import ComplexCover from '../components/ComplexCover'
import Seo from '../components/Seo'
import ShareProfile from '../components/ShareProfile'
import ComplexReviews from '../components/ComplexReviews'
import Spinner from '../components/Spinner'
import { Alert } from '../components/ui'
import { useTranslation } from '../i18n/useTranslation'
import { directionsUrl } from '../utils/directions'

// Public, shareable profile for any listed complex: sportevo.games/c/{slug}.
export default function ComplexProfile() {
  const { t, language } = useTranslation()
  const { slug } = useParams()
  const [profile, setProfile] = useState(null)
  const [error, setError] = useState('')
  const [reload, setReload] = useState(0)
  useEffect(() => {
    const controller = new AbortController()
    api.get(`/complexes/${encodeURIComponent(slug)}`, { signal: controller.signal })
      .then(({ data }) => { setProfile(data.profile); setError('') })
      .catch(e => { if (e.code !== 'ERR_CANCELED') setError(e.response?.status === 404 ? 'This complex is not listed on SportEvo.' : 'Unable to load this complex.') })
    return () => controller.abort()
  }, [slug, reload])
  const { hash } = useLocation()
  useEffect(() => {
    // Links such as "Rate & review" land on the reviews section once the profile has rendered.
    if (profile && hash) document.getElementById(decodeURIComponent(hash.slice(1)))?.scrollIntoView({ block: 'start' })
  }, [profile, hash])
  if (error) return <div className="space-y-4"><Alert message={t(error)} /><Link to="/turfs" className="text-emerald-400">{t('Browse all complexes')}</Link></div>
  if (!profile) return <div className="flex justify-center py-20"><Spinner /></div>
  const description = (language === 'bn' ? profile.description_bn || profile.description_en : profile.description_en || profile.description_bn) || ''
  const phone = profile.phone?.trim()
  return <article className="complex-profile mx-auto max-w-3xl space-y-6">
    <Seo title={profile.name} description={`${profile.name} · ${profile.location}`} path={`/c/${profile.slug}`} image={profile.photo || undefined} />
    {profile.photo && <div className="overflow-hidden rounded-2xl"><ComplexCover src={profile.photo} name={profile.name} /></div>}
    <header>
      {profile.listing_only && <span className="listing-card-badge">{t('Not on SportEvo yet')}</span>}
      <h1 className="mt-2 text-3xl font-bold text-white">{profile.name}</h1>
      <p className="mt-1 text-zinc-400">{profile.location}</p>
      {profile.rating && <p className="mt-1 text-sm text-amber-300">★ {profile.rating.toFixed(1)} <span className="text-zinc-500">({profile.reviews_count})</span></p>}
    </header>
    {profile.sports.length > 0 && <div className="flex flex-wrap gap-1.5">{profile.sports.map(sport => <span key={sport.id} className="rounded-full border border-emerald-900/70 bg-emerald-950/50 px-2.5 py-0.5 text-xs font-medium text-emerald-300">{t(sport.name)}</span>)}</div>}
    {description && <p className="whitespace-pre-line text-zinc-300">{description}</p>}
    {profile.facilities?.length > 0 && <p className="text-sm text-zinc-400">{t('Facilities')}: {profile.facilities.map(f => t(f)).join(', ')}</p>}
    <div className="flex flex-wrap gap-3">
      {profile.book_path && <Link to={profile.book_path} className="sport-button sport-button-primary">{t('View fields & book')}</Link>}
      {!profile.book_path && phone && <a href={'tel:' + phone.replace(/[^+0-9]/g, '')} className="sport-button sport-button-primary">{t('Call to book')}: {phone}</a>}
      {!profile.book_path && !phone && <p className="text-sm text-zinc-500">{t('No public phone number yet')}</p>}
      {directionsUrl(profile) && <a className="sport-button sport-button-secondary" target="_blank" rel="noopener noreferrer" href={directionsUrl(profile)}>{t('Get directions')}</a>}
    </div>
    <ShareProfile url={profile.profile_url} name={profile.name} />
    <ComplexReviews turfId={profile.id} reviews={profile.reviews} onSaved={() => setReload(value => value + 1)} />
  </article>
}
