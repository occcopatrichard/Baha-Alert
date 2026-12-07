import { useCallback, useEffect, useRef, useState } from 'react'
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { api } from './api.js'

const DEFAULT_CENTER = [8.5083, 124.6412]
const REFRESH_MS = 30000

function markerColor(depth) {
  const value = String(depth || '').toLowerCase()
  if (value === 'roof' || value === 'chest') return '#b42318'
  if (value === 'waist') return '#d97706'
  if (value === 'knee') return '#0f766e'
  return '#2563eb'
}

function makeMarker(report) {
  const color = markerColor(report.depth_level)
  return L.divIcon({
    className: 'flood-marker-wrap',
    html: `<span class="flood-marker" style="--marker-color:${color}"></span>`,
    iconSize: [22, 22],
    iconAnchor: [11, 11],
  })
}

function popupContent(report) {
  const root = document.createElement('div')
  root.className = 'map-popup'
  const title = document.createElement('strong')
  title.textContent = report.area_name || 'Flood report'
  const purok = document.createElement('div')
  purok.textContent = report.purok || 'Purok not specified'
  const depth = document.createElement('div')
  depth.textContent = `Water depth: ${report.depth_level || 'Unknown'}`
  const status = document.createElement('div')
  status.textContent = 'Status: Verified'
  root.append(title, purok, depth, status)
  return root
}

export default function LiveFloodMap() {
  const mapElement = useRef(null)
  const mapRef = useRef(null)
  const markersRef = useRef(null)
  const [reports, setReports] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [mapPinError, setMapPinError] = useState('')
  const [lastUpdated, setLastUpdated] = useState(null)

  const refreshReports = useCallback(async () => {
    try {
      const result = await api.get('reports.php?scope=live_map')
      const safeReports = (result.data || []).filter((item) => String(item.status).toLowerCase() === 'verified')
      setReports(safeReports)
      setError('')
      setLastUpdated(new Date())
    } catch (err) {
      setError(err.message || 'Unable to load verified flood reports.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    if (!mapElement.current || mapRef.current) return
    const map = L.map(mapElement.current, { scrollWheelZoom: true }).setView(DEFAULT_CENTER, 14)
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map)
    markersRef.current = L.layerGroup().addTo(map)
    mapRef.current = map
    const resize = () => map.invalidateSize()
    window.addEventListener('resize', resize)
    return () => {
      window.removeEventListener('resize', resize)
      map.remove()
      mapRef.current = null
      markersRef.current = null
    }
  }, [])

  useEffect(() => {
    refreshReports()
    const timer = window.setInterval(refreshReports, REFRESH_MS)
    return () => window.clearInterval(timer)
  }, [refreshReports])

  useEffect(() => {
    const layer = markersRef.current
    if (!layer) return
    layer.clearLayers()
    reports.forEach((report) => {
      const parts = String(report.map_pin || '').split(',').map((value) => Number(value.trim()))
      if (parts.length !== 2 || !parts.every(Number.isFinite)) return
      const [lat, lng] = parts
      if (lat < -90 || lat > 90 || lng < -180 || lng > 180) return
      L.marker([lat, lng], { icon: makeMarker(report) }).bindPopup(popupContent(report)).addTo(layer)
    })
  }, [reports])

  const counts = reports.reduce((result, report) => {
    const key = String(report.depth_level || 'unknown').toLowerCase()
    result[key] = (result[key] || 0) + 1
    return result
  }, {})

  return <section className="live-map-section">
    <div className="map-toolbar">
      <div><p className="eyebrow">VERIFIED INCIDENTS</p><h2>Community flood map</h2><p>Only reports verified by an authorized responder are displayed.</p></div>
      <button className="button button-light" onClick={refreshReports} disabled={loading}>↻ Refresh map</button>
    </div>
    {error && <div className="message message-error" role="alert">{error}</div>}
    <div className="map-stats">
      <div><strong>{reports.length}</strong><span>Verified reports</span></div>
      <div><strong>{counts.ankle || 0}</strong><span>Ankle depth</span></div>
      <div><strong>{counts.knee || 0}</strong><span>Knee depth</span></div>
      <div><strong>{(counts.waist || 0) + (counts.chest || 0) + (counts.roof || 0)}</strong><span>Waist level or higher</span></div>
    </div>
    <div className="map-layout">
      <div className="map-frame"><div ref={mapElement} className="leaflet-map" aria-label="Map of verified flood reports" />{loading && <span className="map-loading">Loading flood reports…</span>}</div>
      <aside className="map-side-panel"><h3>Verified reports</h3><p className="map-side-note">Automatically refreshes every 30 seconds.</p>
        {reports.length === 0 && !loading ? <p className="empty-state">No verified flood reports to display.</p> : <ul className="incident-list">{reports.map((report) => <li key={report.id}><span className="incident-dot" style={{ '--marker-color': markerColor(report.depth_level) }} /><div><strong>{report.area_name || 'Unknown area'}</strong><span>{report.purok || 'Purok not specified'}</span><small>{report.depth_level} depth · {report.created_at ? new Date(String(report.created_at).replace(' ', 'T')).toLocaleString() : 'Date unavailable'}</small></div></li>)}</ul>}
        <div className="map-legend"><strong>Water depth legend</strong><span><i style={{ background: '#2563eb' }} /> Ankle</span><span><i style={{ background: '#0f766e' }} /> Knee</span><span><i style={{ background: '#d97706' }} /> Waist</span><span><i style={{ background: '#b42318' }} /> Chest / Roof</span></div>
      </aside>
    </div>
    <p className="map-updated">{lastUpdated ? `Last updated: ${lastUpdated.toLocaleTimeString()}` : 'Waiting for map data…'} · Refresh interval: 30 seconds</p>
  </section>
}