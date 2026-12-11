// Google Maps directions for a complex.
// Owner-managed complexes use the pin their owner placed. Imported listings only have approximate
// geocoded pins (many share one neighbourhood point), so Google resolves them by name and address.
export function directionsUrl(complex) {
  if (!complex) return null
  const hasPin = complex.latitude != null && complex.longitude != null
  const destination = !complex.listing_only && hasPin
    ? `${complex.latitude},${complex.longitude}`
    : [complex.name, complex.location].filter(Boolean).join(', ')
  return destination ? 'https://www.google.com/maps/dir/?' + new URLSearchParams({ api: '1', destination }) : null
}
