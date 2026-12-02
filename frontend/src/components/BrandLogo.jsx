import { useTranslation } from '../i18n/useTranslation'
import logo from '../assets/brand/sportevo-official-transparent.png'

export default function BrandLogo() {
  const { t } = useTranslation()
  return <img className="sport-logo sport-official-logo" src={logo} alt={t("SportEvo logo")} width="600" height="400" decoding="async" />
}
