import { Link } from 'react-router-dom'
import { useTranslation } from '../i18n/useTranslation'

// A venue SportEvo knows about but that has no owner account yet: a public profile,
// but no online booking — just where it is and how to reach it.
export default function ListingCard({ turf, distance }) {
  const { t } = useTranslation()
  const sports = turf.sports || []
  const phone = turf.phone?.trim()
  return <article className="card listing-card p-5">
    <span className="listing-card-badge">{t('Not on SportEvo yet')}</span>
    <h3 className="mt-3 text-lg font-semibold text-white">{turf.slug ? <Link to={'/c/' + turf.slug} className="hover:text-emerald-400">{turf.name}</Link> : turf.name}</h3>
    <p className="mt-1 text-sm text-zinc-400">{turf.location}</p>
    {Number(turf.reviews_count) > 0 && <p className="mt-1 text-sm text-amber-300">★ {Number(turf.reviews_avg_rating).toFixed(1)} <span className="text-zinc-500">({turf.reviews_count})</span></p>}
    {distance}
    {sports.length > 0 && <div className="mt-3 flex flex-wrap gap-1.5">{sports.map(sport => <span key={sport.id} className="rounded-full border border-emerald-900/70 bg-emerald-950/50 px-2.5 py-0.5 text-xs font-medium text-emerald-300">{t(sport.name)}</span>)}</div>}
    <div className="mt-4 border-t border-zinc-800 pt-3 text-sm">
      {phone
        ? <a className="font-semibold text-emerald-400 hover:text-emerald-300" href={'tel:' + phone.replace(/[^+0-9]/g, '')}>{t('Call to book')}: {phone}</a>
        : <span className="text-zinc-500">{t('No public phone number yet')}</span>}
      {turf.slug && <Link to={'/c/' + turf.slug + '#reviews-heading'} className="mt-2 block text-xs font-semibold text-zinc-400 hover:text-emerald-400">{t('Rate & review')} →</Link>}
    </div>
  </article>
}
