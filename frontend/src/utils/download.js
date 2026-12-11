import api from '../api/client'

// Fetch an authenticated file and save it with the server-provided filename.
export async function downloadFile(url, fallbackName) {
  const response = await api.get(url, { responseType: 'blob' })
  const name = /filename="?([^";]+)"?/.exec(response.headers['content-disposition'] || '')?.[1] || fallbackName
  const href = URL.createObjectURL(response.data)
  const link = Object.assign(document.createElement('a'), { href, download: name })
  document.body.appendChild(link)
  link.click()
  link.remove()
  setTimeout(() => URL.revokeObjectURL(href), 1000)
}
