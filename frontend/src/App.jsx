
import { useCallback, useEffect, useMemo, useState } from 'react'
import { api } from './api.js'
import LiveFloodMap from './LiveFloodMap.jsx'
import './App.css'

const tabs = [
  { id: 'reports', label: 'Flood reports' },
  { id: 'areas', label: 'Areas' },
  { id: 'alerts', label: 'Alert levels' },
]

const depths = ['ankle', 'knee', 'waist', 'chest', 'roof']
const statuses = ['pending', 'verified', 'rejected', 'resolved']
const alertLevels = ['normal', 'yellow_advisory', 'orange_warning', 'red_evacuation']

function dateLabel(value) {
  if (!value) return '—'
  const date = new Date(String(value).replace(' ', 'T'))
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString()
}

function App() {
  const [user, setUser] = useState(null)
  const [tab, setTab] = useState('reports')
  const [view, setView] = useState('map')
  const [areas, setAreas] = useState([])
  const [reports, setReports] = useState([])
  const [alerts, setAlerts] = useState([])
  const [loading, setLoading] = useState(true)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')
  const [editing, setEditing] = useState(null)
  const [form, setForm] = useState({})


  const [photoFile, setPhotoFile] = useState(null)
  const [photoPreview, setPhotoPreview] = useState('')

  const [login, setLogin] = useState({
    email: 'ana.mdrrmo@bahaalert.local',
    password: ''
  })

  const [showSignup, setShowSignup] = useState(false)
  const [signup, setSignup] = useState({
    full_name: '',
    email: '',
    password: '',
    confirmPassword: ''
  })

  const isMdrrmo = user?.role === 'mdrrmo_staff'
  const canReviewReports = ['barangay_responder', 'mdrrmo_staff'].includes(user?.role)

  const loadData = useCallback(async () => {
    setLoading(true)
    setError('')

    try {
      const auth = await api.get('auth.php')
      setUser(auth.user || null)

      const [areaResult, alertResult] = await Promise.all([
        api.get('areas.php'),
        api.get('alerts.php')
      ])

      setAreas(areaResult.data || [])
      setAlerts(alertResult.data || [])

      try {
        const reportResult = await api.get(
          auth.user && ['barangay_responder', 'mdrrmo_staff'].includes(auth.user.role)
            ? 'reports.php?scope=queue'
            : 'reports.php'
        )

        setReports(reportResult.data || [])
      } catch (reportError) {
        setReports([])
        if (auth.user) throw reportError
      }
    } catch (err) {
      setError(err.message || 'Unable to load records.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadData()
  }, [loadData])

  const setField = (key, value) => {
    setForm((current) => ({ ...current, [key]: value }))
  }



const handleAreaChange = (areaId) => {
  const selectedArea = areas.find(
    (area) => String(area.id) === String(areaId)
  )

  setForm((current) => ({
    ...current,
    area_id: areaId,
    map_pin:
      selectedArea?.latitude != null &&
      selectedArea?.longitude != null
        ? `${selectedArea.latitude},${selectedArea.longitude}`
        : ''
  }))
}


  const startCreate = () => {
    setEditing('new')

    setPhotoFile(null)
    setPhotoPreview('')

    if (tab === 'reports') {
  const defaultArea = areas[0]

  setForm({
    area_id: defaultArea?.id || '',
    depth_level: 'ankle',
    map_pin:
      defaultArea?.latitude != null &&
      defaultArea?.longitude != null
        ? `${defaultArea.latitude},${defaultArea.longitude}`
        : '',
    photo_url: ''
  })
}

    if (tab === 'areas') {
      setForm({ name: '', purok: '', description: '' })
    }

    if (tab === 'alerts') {
      setForm({
        area_id: areas[0]?.id || '',
        level: 'yellow_advisory',
        message: ''
      })
    }

    setError('')
    setNotice('')
  }

  const startEdit = (record) => {
    setEditing(record.id)

    setForm(
      tab === 'reports'
        ? { status: record.status, depth_level: record.depth_level }
        : tab === 'areas'
          ? {
              name: record.name,
              purok: record.purok,
              description: record.description || ''
            }
          : {
              area_id: record.area_id,
              level: record.level,
              message: record.message
            }
    )

    setError('')
    setNotice('')
  }

  
const cancelEdit = () => {
  setEditing(null)
  setForm({})
  setPhotoFile(null)
  setPhotoPreview('')
}


  // Save records with frontend map-pin validation
  async function saveRecord(event) {
    event.preventDefault()
    setError('')
    setNotice('')

    const isNew = editing === 'new'
    const id = editing
    const endpoint = `${tab}.php`

    let normalizedMapPin = ''

    // Validate coordinates before sending a new flood report
    if (tab === 'reports' && isNew) {
      const mapPin = String(form.map_pin || '').trim()
      const parts = mapPin.split(',')

      if (
        !mapPin ||
        parts.length !== 2 ||
        !parts[0].trim() ||
        !parts[1].trim()
      ) {
        setError(
          'Please enter map coordinates in latitude,longitude format.'
        )
        return
      }

      const latitude = Number(parts[0].trim())
      const longitude = Number(parts[1].trim())

      if (!Number.isFinite(latitude) || !Number.isFinite(longitude)) {
        setError('Invalid map pin. Coordinates must be valid numbers.')
        return
      }

      if (latitude < -90 || latitude > 90) {
        setError(
          'Invalid latitude. Please enter a value between -90 and 90.'
        )
        return
      }

      if (longitude < -180 || longitude > 180) {
        setError(
          'Invalid longitude. Please enter a value between -180 and 180.'
        )
        return
      }

      normalizedMapPin = `${latitude},${longitude}`
    }

    setBusy(true)

    try {
      if (tab === 'reports') {
        if (isNew) {
          await api.post(endpoint, {
            ...form,
            area_id: Number(form.area_id),
            map_pin: normalizedMapPin
          })
        } else {
          await api.put(endpoint, { id, ...form })
        }
      } else if (tab === 'areas') {
        if (isNew) {
          await api.post(endpoint, form)
        } else {
          await api.put(endpoint, { id, ...form })
        }
      } else {
        const body = {
          ...form,
          area_id: Number(form.area_id)
        }

        if (isNew) {
          await api.post(endpoint, body)
        } else {
          await api.put(endpoint, { id, ...body })
        }
      }

      setNotice(
        isNew
          ? 'Record created successfully.'
          : 'Record updated successfully.'
      )

      cancelEdit()
      await loadData()
    } catch (err) {
      setError(
        err.message ||
        'Failed to save the record. Please check your connection and try again.'
      )
    } finally {
      setBusy(false)
    }
  }

  async function deleteRecord(record) {
    const label =
      tab === 'reports'
        ? `flood report #${record.id}`
        : tab === 'areas'
          ? `${record.name} — ${record.purok}`
          : `alert #${record.id}`

    if (!window.confirm(`Delete ${label}? This action cannot be undone.`)) {
      return
    }

    setBusy(true)
    setError('')
    setNotice('')

    try {
      await api.del(`${tab}.php?id=${record.id}`)
      setNotice('Record deleted successfully.')
      await loadData()
    } catch (err) {
      setError(err.message || 'Could not delete this record.')
    } finally {
      setBusy(false)
    }
  }

  async function signIn(event) {
    event.preventDefault()
    setBusy(true)
    setError('')
    setNotice('')

    try {
      await api.post('auth.php', login)
      setLogin((v) => ({ ...v, password: '' }))
      setNotice('Signed in successfully.')
      await loadData()
    } catch (err) {
      setError(err.message || 'Sign in failed.')
    } finally {
      setBusy(false)
    }
  }

  async function signUp(event) {
    event.preventDefault()
    setError('')
    setNotice('')

    if (signup.password !== signup.confirmPassword) {
      setError('Passwords do not match.')
      return
    }

    if (signup.password.length < 8) {
      setError('Password must be at least 8 characters.')
      return
    }

    setBusy(true)

    try {
      await api.post('auth.php', {
        action: 'signup',
        full_name: signup.full_name,
        email: signup.email,
        password: signup.password
      })

      setSignup({
        full_name: '',
        email: '',
        password: '',
        confirmPassword: ''
      })

      setNotice('Account created successfully! Welcome to BahaAlert.')
      await loadData()
    } catch (err) {
      setError(err.message || 'Registration failed.')
    } finally {
      setBusy(false)
    }
  }

  async function signOut() {
    setBusy(true)
    setError('')

    try {
      await api.del('auth.php')
      setUser(null)
      setNotice('You have been signed out.')
      await loadData()
    } catch (err) {
      setError(err.message)
    } finally {
      setBusy(false)
    }
  }

  const rows = useMemo(
    () =>
      tab === 'reports'
        ? reports
        : tab === 'areas'
          ? areas
          : alerts,
    [tab, reports, areas, alerts]
  )

  return (
    <main className="page-shell">
      <header className="topbar">
        <a className="brand" href="#top">
          <span className="brand-mark">B</span>
          <span>
            <strong>BahaAlert</strong>
            <small>Community Flood Monitoring</small>
          </span>
        </a>

        <nav className="main-nav" aria-label="Main navigation">
          <button
            className={view === 'map' ? 'main-nav-active' : ''}
            onClick={() => {
              setView('map')
              setError('')
              setNotice('')
            }}
          >
            Live Flood Map
          </button>

          <button
            className={view === 'records' ? 'main-nav-active' : ''}
            onClick={() => {
              setView('records')
              setError('')
              setNotice('')
            }}
          >
            Manage Records
          </button>
        </nav>

        <div className="account-area">
          {user ? (
            <>
              <span className="user-label">
                {user.full_name}
                <small>{user.role.replaceAll('_', ' ')}</small>
              </span>
              <button
                className="button button-light"
                onClick={signOut}
                disabled={busy}
              >
                Log out
              </button>
            </>
          ) : (
            <span className="signed-out">Not signed in</span>
          )}
        </div>
      </header>

      <section className="welcome" id="top">
        <div>
          <p className="eyebrow">STA. LUMINA · COMMUNITY SAFETY</p>
          <h1>
            {view === 'map'
              ? 'Live flood monitoring'
              : 'Manage community records'}
          </h1>
          <p className="subheading">
            {view === 'map'
              ? 'Verified community flood reports, updated automatically.'
              : 'Create, review, update, and remove BahaAlert records.'}
          </p>
        </div>

        <span className="connection-pill">
          {user
            ? `Signed in · ${user.role.replaceAll('_', ' ')}`
            : 'Public read-only view'}
        </span>
      </section>

      {view === 'records' && !user && (
        <>
          <section className="login-panel">
            <div>
              <p className="eyebrow">STAFF ACCESS</p>
              <h2>Sign in to manage records</h2>
              <p>
                Use an existing BahaAlert account. Public visitors can view
                areas, alerts, and verified reports.
              </p>
            </div>

            {!showSignup ? (
              <form className="login-form" onSubmit={signIn}>
                <label>
                  Email
                  <input
                    type="email"
                    value={login.email}
                    onChange={(e) =>
                      setLogin({ ...login, email: e.target.value })
                    }
                    required
                  />
                </label>

                <label>
                  Password
                  <input
                    type="password"
                    value={login.password}
                    onChange={(e) =>
                      setLogin({ ...login, password: e.target.value })
                    }
                    placeholder="Enter account password"
                    required
                  />
                </label>

                <button className="button button-primary" disabled={busy}>
                  Sign in
                </button>

                <p>
                  Don't have an account?{' '}
                  <button
                    type="button"
                    className="text-button"
                    onClick={() => {
                      setShowSignup(true)
                      setError('')
                      setNotice('')
                    }}
                  >
                    Sign up
                  </button>
                </p>
              </form>
            ) : (
              <form className="login-form" onSubmit={signUp}>
                <h3>Create Resident Account</h3>

                <label>
                  Full name
                  <input
                    type="text"
                    value={signup.full_name}
                    onChange={(e) =>
                      setSignup({ ...signup, full_name: e.target.value })
                    }
                    maxLength={120}
                    placeholder="Enter your full name"
                    required
                  />
                </label>

                <label>
                  Email
                  <input
                    type="email"
                    value={signup.email}
                    onChange={(e) =>
                      setSignup({ ...signup, email: e.target.value })
                    }
                    maxLength={150}
                    placeholder="Enter your email"
                    required
                  />
                </label>

                <label>
                  Password
                  <input
                    type="password"
                    value={signup.password}
                    onChange={(e) =>
                      setSignup({ ...signup, password: e.target.value })
                    }
                    minLength={8}
                    placeholder="At least 8 characters"
                    required
                  />
                </label>

                <label>
                  Confirm password
                  <input
                    type="password"
                    value={signup.confirmPassword}
                    onChange={(e) =>
                      setSignup({
                        ...signup,
                        confirmPassword: e.target.value
                      })
                    }
                    minLength={8}
                    placeholder="Re-enter your password"
                    required
                  />
                </label>

                <button className="button button-primary" disabled={busy}>
                  {busy ? 'Creating account...' : 'Create account'}
                </button>

                <p>
                  Already have an account?{' '}
                  <button
                    type="button"
                    className="text-button"
                    onClick={() => {
                      setShowSignup(false)
                      setError('')
                      setNotice('')
                    }}
                  >
                    Sign in
                  </button>
                </p>

                <small>New accounts are registered as Residents.</small>
              </form>
            )}
          </section>

          
<section className="demo-accounts" aria-labelledby="demo-accounts-title">

  <div className="demo-heading">
    <div>
      <p className="eyebrow">QUICK ACCESS</p>
      <h2 id="demo-accounts-title">Demo accounts</h2>
      <p className="demo-subtitle">
        Select an account to quickly fill in the login credentials.
      </p>
    </div>

    <span className="demo-presentation-label">
      For project presentation
    </span>
  </div>

  <div className="demo-grid">
    {[
      {
        role: 'Resident',
        email: 'juan.resident@bahaalert.local',
        password: 'password',
        access: 'Submit and view flood reports',
        icon: 'R'
      },
      {
        role: 'Barangay Responder',
        email: 'pedro.responder@bahaalert.local',
        password: 'password',
        access: 'Review and update assigned reports',
        icon: 'B'
      },
      {
        role: 'MDRRMO Staff',
        email: 'ana.mdrrmo@bahaalert.local',
        password: 'password',
        access: 'Manage reports, areas, and alerts',
        icon: 'M'
      }
    ].map((account) => (
      <article className="demo-card" key={account.role}>

        <div className="demo-card-top">
          <div className="demo-avatar">
            {account.icon}
          </div>

          <div className="demo-role-info">
            <h3>{account.role}</h3>
            <p>{account.access}</p>
          </div>

          <span className="demo-role-badge">DEMO</span>
        </div>

        <div className="demo-credentials">

          <div className="demo-credential-row">
            <span>Email</span>
            <strong title={account.email}>
              {account.email}
            </strong>
          </div>

          <div className="demo-credential-row">
            <span>Password</span>
            <strong>{account.password}</strong>
          </div>

        </div>

        <button
          type="button"
          className="button button-demo"
          disabled={busy}
          onClick={() => {
            setLogin({
              email: account.email,
              password: account.password
            })

            setError('')
            setNotice(
              `${account.role} demo credentials filled in.`
            )
          }}
        >
          Use this account
          <span aria-hidden="true">→</span>
        </button>

      </article>
    ))}
  </div>

  <p className="demo-footnote">
    Demo credentials are for local classroom testing.
    Change or remove them before deploying the system publicly.
  </p>

</section>

        </>
      )}

      {error && (
        <div className="message message-error" role="alert">
          {error}
        </div>
      )}

      {notice && (
        <div className="message message-success" role="status">
          {notice}
        </div>
      )}

      {view === 'map' ? (
        <LiveFloodMap />
      ) : (
        <section className="section-block">
          <div className="section-heading">
            <div>
              <p className="eyebrow">CRUD WORKSPACE</p>
              <h2>System records</h2>
            </div>

            <button
              className="button button-light"
              onClick={loadData}
              disabled={loading || busy}
            >
              ↻ Refresh
            </button>
          </div>

          
            <nav className="tabs record-tabs" aria-label="Record type">
              {tabs.map((item) => {
                const count =
                  item.id === 'reports'
                    ? reports.length
                    : item.id === 'areas'
                      ? areas.length
                      : alerts.length

                return (
                  <button
                    key={item.id}
                    className={`tab ${
                      tab === item.id ? 'tab-active' : ''
                    }`}
                    onClick={() => {
                      setTab(item.id)
                      cancelEdit()
                      setError('')
                      setNotice('')
                    }}
                  >
                    <span className="tab-label">{item.label}</span>
                    <span className="tab-count">{count}</span>
                  </button>
                )
              })}
            </nav>


          <div className="toolbar">
            <div>
              <strong>{tabs.find((item) => item.id === tab).label}</strong>
              <p>
                {tab === 'reports'
                  ? 'Residents submit reports; authorized responders review their status.'
                  : tab === 'areas'
                    ? 'MDRRMO staff maintain the barangay and purok directory.'
                    : 'MDRRMO staff publish official area alert levels.'}
              </p>
            </div>

            {((tab === 'reports' && Boolean(user)) ||
              (tab !== 'reports' && isMdrrmo)) && (
              <button
                className="button button-primary"
                onClick={startCreate}
                disabled={busy}
              >
                ＋ Add{' '}
                {tab === 'reports'
                  ? 'report'
                  : tab === 'areas'
                    ? 'area'
                    : 'alert'}
              </button>
            )}
          </div>

          {editing !== null && (
            <form className="editor-card" onSubmit={saveRecord}>
              <div className="editor-heading">
                <h3>
                  {editing === 'new' ? 'Add new record' : 'Edit record'}
                </h3>

                <button
                  type="button"
                  className="icon-button"
                  onClick={cancelEdit}
                  aria-label="Close"
                >
                  ×
                </button>
              </div>

              {tab === 'reports' && (
                <>
                  {editing === 'new' && (
                      
                  <label>
                    Area
                    <select
                      value={form.area_id || ''}
                      onChange={(e) => handleAreaChange(e.target.value)}
                      required
                    >
                      <option value="">Select an area</option>

                      {areas.map((a) => (
                        <option key={a.id} value={a.id}>
                          {a.name} · {a.purok}
                        </option>
                      ))}
                    </select>
                  </label>

                  )}

                  <div className="form-grid">
                    <label>
                      Water depth
                      <select
                        value={form.depth_level || 'ankle'}
                        onChange={(e) =>
                          setField('depth_level', e.target.value)
                        }
                      >
                        {depths.map((v) => (
                          <option key={v}>{v}</option>
                        ))}
                      </select>
                    </label>

                    {editing !== 'new' && (
                      <label>
                        Report status
                        <select
                          value={form.status || 'pending'}
                          onChange={(e) =>
                            setField('status', e.target.value)
                          }
                        >
                          {statuses.map((v) => (
                            <option key={v}>{v}</option>
                          ))}
                        </select>
                      </label>
                    )}
                  </div>

                  {editing === 'new' && (
                    <>
                      
                    <label>
                      Map Pin (latitude, longitude)
                      <input
                        type="text"
                        value={form.map_pin || ''}
                        placeholder="Coordinates will appear here"
                        readOnly
                        required
                      />
                      <small>
                        Automatically filled using the coordinates of the selected area.
                      </small>
                    </label>


                      
                    <label className="photo-upload-label">
                      Flood Evidence Photo (Optional)

                      <div className="photo-upload-control">
                        <span className="photo-upload-button">
                          <span aria-hidden="true">＋</span>
                          Choose Photo
                        </span>

                        <span className="photo-upload-filename">
                          {photoFile?.name || 'No photo selected'}
                        </span>

                        <input
                          type="file"
                          accept="image/jpeg,image/png,image/webp"
                          aria-label="Choose flood evidence photo"
                          onChange={(e) => {
                            const file = e.target.files?.[0]

                            if (!file) return

                            if (file.size > 5 * 1024 * 1024) {
                              setError('Photo must not exceed 5 MB.')
                              e.target.value = ''
                              return
                            }

                            if (photoPreview) {
                              URL.revokeObjectURL(photoPreview)
                            }

                            setError('')
                            setPhotoFile(file)
                            setPhotoPreview(URL.createObjectURL(file))

                            // Allow selecting the same file again later.
                            e.target.value = ''
                          }}
                        />
                      </div>

                      <small>
                        Upload a photo showing the flooded area.
                        JPG, PNG or WEBP. Maximum 5 MB.
                      </small>
                    </label>

                    {photoPreview && (
                      <div className="photo-preview">
                        <img
                          src={photoPreview}
                          alt="Flood evidence preview"
                        />

                        <button
                          type="button"
                          className="button button-light"
                          onClick={() => {
                            URL.revokeObjectURL(photoPreview)
                            setPhotoFile(null)
                            setPhotoPreview('')
                          }}
                        >
                          Remove photo
                        </button>
                      </div>
                    )}

                    </>
                  )}
                </>
              )}

              {tab === 'areas' && (
                <>
                  <div className="form-grid">
                    <label>
                      Barangay / zone name
                      <input
                        value={form.name || ''}
                        onChange={(e) =>
                          setField('name', e.target.value)
                        }
                        required
                      />
                    </label>

                    <label>
                      Purok / sitio
                      <input
                        value={form.purok || ''}
                        onChange={(e) =>
                          setField('purok', e.target.value)
                        }
                        required
                      />
                    </label>
                  </div>

                  <label>
                    Description
                    <textarea
                      rows="3"
                      value={form.description || ''}
                      onChange={(e) =>
                        setField('description', e.target.value)
                      }
                    />
                  </label>
                </>
              )}

              {tab === 'alerts' && (
                <>
                  <label>
                    Area
                    <select
                      value={form.area_id || ''}
                      onChange={(e) =>
                        setField('area_id', e.target.value)
                      }
                      required
                    >
                      {areas.map((a) => (
                        <option key={a.id} value={a.id}>
                          {a.name} · {a.purok}
                        </option>
                      ))}
                    </select>
                  </label>

                  <label>
                    Alert level
                    <select
                      value={form.level || 'yellow_advisory'}
                      onChange={(e) =>
                        setField('level', e.target.value)
                      }
                    >
                      {alertLevels.map((v) => (
                        <option key={v} value={v}>
                          {v.replaceAll('_', ' ')}
                        </option>
                      ))}
                    </select>
                  </label>

                  <label>
                    Public message
                    <textarea
                      rows="3"
                      value={form.message || ''}
                      onChange={(e) =>
                        setField('message', e.target.value)
                      }
                      required
                    />
                  </label>
                </>
              )}

              <div className="form-actions">
                <button
                  type="button"
                  className="button button-light"
                  onClick={cancelEdit}
                >
                  Cancel
                </button>

                <button
                  className="button button-primary"
                  disabled={busy}
                >
                  {busy ? 'Saving…' : 'Save record'}
                </button>
              </div>
            </form>
          )}

          {loading ? (
            <div className="empty-state">Loading records…</div>
          ) : rows.length === 0 ? (
            <div className="empty-state">
              No records available for this view.
            </div>
          ) : (
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    {tab === 'reports' ? (
                      <>
                        <th>Area</th>
                        <th>Purok</th>
                        <th>Depth</th>
                        <th>Status</th>
                        <th>Map pin</th>
                        <th>Reported</th>
                      </>
                    ) : tab === 'areas' ? (
                      <>
                        <th>Barangay / zone</th>
                        <th>Purok</th>
                        <th>Description</th>
                      </>
                    ) : (
                      <>
                        <th>Area</th>
                        <th>Alert level</th>
                        <th>Message</th>
                        <th>Posted by</th>
                        <th>Date</th>
                      </>
                    )}
                    <th>Actions</th>
                  </tr>
                </thead>

                <tbody>
                  {rows.map((r) => (
                    <tr key={r.id}>
                      {tab === 'reports' ? (
                        <>
                          <td>
                            <strong>
                              {r.area_name || `Area #${r.area_id}`}
                            </strong>
                          </td>
                          <td>{r.purok || '—'}</td>
                          <td>
                            <span className="depth-tag">
                              {r.depth_level}
                            </span>
                          </td>
                          <td>
                            <span
                              className={`state-tag state-${r.status}`}
                            >
                              {r.status}
                            </span>
                          </td>
                          <td>{r.map_pin}</td>
                          <td>{dateLabel(r.created_at)}</td>
                        </>
                      ) : tab === 'areas' ? (
                        <>
                          <td><strong>{r.name}</strong></td>
                          <td>{r.purok}</td>
                          <td className="description-cell">
                            {r.description || '—'}
                          </td>
                        </>
                      ) : (
                        <>
                          <td>
                            <strong>{r.area_name}</strong>
                            <small>{r.purok}</small>
                          </td>
                          <td>
                            <span
                              className={`state-tag state-${r.level}`}
                            >
                              {r.level?.replaceAll('_', ' ')}
                            </span>
                          </td>
                          <td className="description-cell">
                            {r.message}
                          </td>
                          <td>
                            {r.posted_by_name || `User #${r.posted_by}`}
                          </td>
                          <td>{dateLabel(r.created_at)}</td>
                        </>
                      )}

                      <td>
                        <div className="row-actions">
                          {((tab === 'reports' && canReviewReports) ||
                            (tab !== 'reports' && isMdrrmo)) && (
                            <button
                              className="text-button"
                              onClick={() => startEdit(r)}
                            >
                              Edit
                            </button>
                          )}

                          {isMdrrmo && (
                            <button
                              className="text-button text-danger"
                              onClick={() => deleteRecord(r)}
                              disabled={busy}
                            >
                              Delete
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {!user && (
            <p className="permission-note">
              Sign in to create or edit records. Delete, area management,
              and alert management are restricted to MDRRMO staff.
            </p>
          )}

          {user && !isMdrrmo && (
            <p className="permission-note">
              Your role has limited permissions. The PHP API enforces
              access rules even if someone bypasses this interface.
            </p>
          )}
        </section>
      )}

      <footer className="footer">
        <span>BAHAALERT · COMMUNITY FLOOD REPORTS</span>
        <span>React → PHP API → MySQL</span>
      </footer>
    </main>
  )
}

export default App
