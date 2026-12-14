import { useEffect, useState } from 'react'
import api, { apiErrorMessage } from '../../api/client'
import './Announcements.css'

export default function Announcements() {
  const [history, setHistory] = useState([])
  const [sites, setSites] = useState([])
  const [ready, setReady] = useState(false)
  const [attempt, setAttempt] = useState(0)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState('')
  const [audience, setAudience] = useState('')
  const [notice, setNotice] = useState('')

  useEffect(() => {
    let active = true
    Promise.all([api.get('/announcements'), api.get('/customers')]).then(([updates, customers]) => {
      if (!active) return
      setHistory(updates.data.data)
      setSites(customers.data.data.filter(site => site.active))
      setReady(true)
      setError('')
    }).catch(err => { if (active) setError(apiErrorMessage(err)) })
    return () => { active = false }
  }, [attempt])

  async function publish(event) {
    event.preventDefault()
    if (saving || !ready) return
    const form = event.currentTarget
    const fields = new FormData(form)
    setSaving(true)
    setError('')
    setNotice('')
    try {
      const { data } = await api.post('/announcements', {
        title: fields.get('title'), message: fields.get('message'),
        audience: audience === 'all' ? 'all' : 'site',
        ...(audience === 'all' ? {} : { customer_id: Number(audience) }),
      })
      setHistory(previous => [data.data, ...previous])
      form.reset()
      setAudience('')
      setNotice('Announcement published.')
    } catch (err) {
      setError(apiErrorMessage(err))
    } finally {
      setSaving(false)
    }
  }

  return <div className="announcements-page">
    {error && <p role="alert">{error} {!ready && <button onClick={() => setAttempt(attempt + 1)}>Retry</button>}</p>}
    {notice && <p role="status">{notice}</p>}
    <form onSubmit={publish}>
      <fieldset disabled={saving || !ready}>
        <legend>New announcement</legend>
        <label>Title<input name="title" required maxLength={255} /></label>
        <label>Message<textarea name="message" required rows={5} maxLength={10000} /></label>
        <label>Send to<select required value={audience} onChange={e => setAudience(e.target.value)}>
          <option value="" disabled>Choose an audience</option>
          <option value="all">All customer sites</option>
          <optgroup label="One customer site">{sites.map(site =>
            <option key={site.id} value={site.id}>{site.name} (#{site.id})</option>
          )}</optgroup>
        </select></label>
        <button className="btn-primary-add" disabled={!audience}>{saving ? 'Publishing…' : 'Publish'}</button>
      </fieldset>
    </form>
    <section>
      <h2>Published announcements</h2>
      {!ready && !error && <p>Loading announcements…</p>}
      {ready && !history.length && <p>No announcements yet.</p>}
      {history.map(item => <article key={item.id}>
        <h3>{item.title}</h3>
        <small>{item.customer ? item.customer.name + ' (#' + item.customer.id + ')' : 'All customer sites'} · {new Date(item.created_at).toLocaleString()}{item.author && ' · ' + item.author.name}</small>
        <p>{item.message}</p>
      </article>)}
    </section>
  </div>
}
