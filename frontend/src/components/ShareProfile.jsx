import { useState } from 'react'
import { useTranslation } from '../i18n/useTranslation'

// Shareable profile link with one-tap sharing to Facebook, LinkedIn and WhatsApp.
export default function ShareProfile({ url, name, compact = false }) {
  const { t } = useTranslation()
  const [copied, setCopied] = useState(false)
  if (!url) return null
  const encoded = encodeURIComponent(url)
  const text = encodeURIComponent(`${name} on SportEvo: ${url}`)
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url)
    } catch {
      // Older browsers: fall back to selecting the visible link text.
      const range = document.createRange()
      const node = document.getElementById('profile-link-' + url)
      if (!node) return
      range.selectNodeContents(node); window.getSelection()?.removeAllRanges(); window.getSelection()?.addRange(range)
      document.execCommand?.('copy')
    }
    setCopied(true)
    setTimeout(() => setCopied(false), 2000)
  }
  const nativeShare = typeof navigator !== 'undefined' && navigator.share
    ? () => navigator.share({ title: name, url }).catch(() => {}) : null
  const links = [
    ['Facebook', `https://www.facebook.com/sharer/sharer.php?u=${encoded}`],
    ['LinkedIn', `https://www.linkedin.com/sharing/share-offsite/?url=${encoded}`],
    ['WhatsApp', `https://wa.me/?text=${text}`],
  ]
  return <div className={'share-profile' + (compact ? ' share-profile-compact' : '')}>
    {!compact && <p className="share-profile-label">{t('Profile link')}</p>}
    <div className="share-profile-url"><span id={'profile-link-' + url}>{url}</span><button type="button" onClick={copy}>{copied ? t('Copied') : t('Copy link')}</button></div>
    <div className="share-profile-buttons">
      {links.map(([label, href]) => <a key={label} href={href} target="_blank" rel="noopener noreferrer">{t('Share on {value0}', { value0: label })}</a>)}
      {nativeShare && <button type="button" onClick={nativeShare}>{t('More…')}</button>}
    </div>
  </div>
}
