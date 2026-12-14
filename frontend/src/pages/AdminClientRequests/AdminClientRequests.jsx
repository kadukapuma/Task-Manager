import { useEffect, useState } from 'react'
import { useOutletContext } from 'react-router-dom'
import api, { apiErrorMessage } from '../../api/client'
import Modal from '../../components/Modal/Modal'
import StaffPicker from '../../components/StaffPicker/StaffPicker'
import { LogoLoader } from '../../components/Loader/Loader'
import { attachmentIcon, formatFileSize } from '../../utils/attachments'
import './AdminClientRequests.css'

const TASK_TYPES = ['New', 'Error', 'Installation', 'Maintenance', 'Modification']
const PRIORITIES = ['Normal', 'Urgent', 'Fire']
const FILTERS = ['Pending', 'Accepted', 'Rejected', 'All']

const slug = (value) => value.toLowerCase().replace(/\s+/g, '-')

async function openRequestAttachment(requestId, attachment) {
  const { data } = await api.get(`/client-requests/${requestId}/attachments/${attachment.id}`, { responseType: 'blob' })
  const url = URL.createObjectURL(data)
  window.open(url, '_blank', 'noopener')
  setTimeout(() => URL.revokeObjectURL(url), 60000)
}

export default function AdminClientRequests() {
  const { refreshPendingRequests: onReviewed } = useOutletContext() ?? {}
  const [requests, setRequests] = useState([])
  const [staff, setStaff] = useState([])
  const [filter, setFilter] = useState('Pending')
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [notice, setNotice] = useState('')

  const [accepting, setAccepting] = useState(null)
  const [acceptForm, setAcceptForm] = useState(null)
  const [rejecting, setRejecting] = useState(null)
  const [rejectReason, setRejectReason] = useState('')
  const [saving, setSaving] = useState(false)
  const [modalError, setModalError] = useState('')

  function load() {
    setLoading(true)
    setError('')
    api
      .get('/client-requests', { params: filter === 'All' ? {} : { status: filter } })
      .then(({ data }) => setRequests(data.data))
      .catch((err) => setError(apiErrorMessage(err, 'Could not load client requests.')))
      .finally(() => setLoading(false))
  }

  useEffect(load, [filter])

  useEffect(() => {
    api
      .get('/users')
      .then(({ data }) => setStaff(data.filter((u) => u.role === 'staff' && u.active !== false)))
      .catch(() => setStaff([]))
  }, [])

  function openAccept(request) {
    setModalError('')
    setAccepting(request)
    setAcceptForm({
      title: request.title,
      task_type: request.task_type,
      priority: request.priority,
      description: request.description || '',
      assigned_staff_id: '',
      estimated_minutes: '',
      due_date: '',
    })
  }

  function openReject(request) {
    setModalError('')
    setRejectReason('')
    setRejecting(request)
  }

  function finishReview(updated, message) {
    setRequests((prev) =>
      filter === 'All' ? prev.map((r) => (r.id === updated.id ? updated : r)) : prev.filter((r) => r.id !== updated.id),
    )
    setNotice(message)
    onReviewed?.()
  }

  async function submitAccept(e) {
    e.preventDefault()
    setSaving(true)
    setModalError('')
    try {
      const payload = {
        ...acceptForm,
        assigned_staff_id: acceptForm.assigned_staff_id || null,
        estimated_minutes: acceptForm.estimated_minutes === '' ? null : Number(acceptForm.estimated_minutes),
        due_date: acceptForm.due_date || null,
      }
      const { data } = await api.post(`/client-requests/${accepting.id}/accept`, payload)
      finishReview(data.data, data.message)
      setAccepting(null)
    } catch (err) {
      setModalError(apiErrorMessage(err, 'Could not accept this request.'))
    } finally {
      setSaving(false)
    }
  }

  async function submitReject(e) {
    e.preventDefault()
    setSaving(true)
    setModalError('')
    try {
      const { data } = await api.post(`/client-requests/${rejecting.id}/reject`, { rejection_reason: rejectReason })
      finishReview(data.data, data.message)
      setRejecting(null)
    } catch (err) {
      setModalError(apiErrorMessage(err, 'Could not reject this request.'))
    } finally {
      setSaving(false)
    }
  }

  const setField = (key, value) => setAcceptForm((f) => ({ ...f, [key]: value }))

  return (
    <div className="client-requests-container">
      <div className="client-requests-top-card">
        <div className="client-requests-title-group">
          <h2>Help Desk Inbox</h2>
          <span className="task-count-badge">{requests.length} shown</span>
        </div>
        <div className="client-requests-filters" role="tablist">
          {FILTERS.map((f) => (
            <button
              key={f}
              type="button"
              role="tab"
              aria-selected={filter === f}
              className={`client-requests-filter ${filter === f ? 'active' : ''}`}
              onClick={() => setFilter(f)}
            >
              {f}
            </button>
          ))}
        </div>
      </div>

      {error && (
        <div className="alert-error">
          <i className="fa-solid fa-triangle-exclamation" aria-hidden="true" /> {error}
        </div>
      )}
      {notice && (
        <div className="client-requests-notice" role="status">
          <i className="fa-solid fa-circle-check" aria-hidden="true" /> {notice}
          <button type="button" onClick={() => setNotice('')} aria-label="Dismiss">
            <i className="fa-solid fa-xmark" aria-hidden="true" />
          </button>
        </div>
      )}

      {loading ? (
        <div className="task-empty-state">
          <LogoLoader size={48} />
          <span className="task-empty-desc">Loading client requests…</span>
        </div>
      ) : requests.length === 0 ? (
        <div className="task-empty-state">
          <div className="task-empty-icon"><i className="fa-solid fa-inbox" aria-hidden="true" /></div>
          <div className="task-empty-title">Nothing here</div>
          <p className="task-empty-desc">
            {filter === 'Pending' ? 'No client requests are waiting for review.' : `No ${filter.toLowerCase()} requests.`}
          </p>
        </div>
      ) : (
        <div className="client-requests-list">
          {requests.map((r) => (
            <article key={r.id} className="client-request-card">
              <header className="client-request-head">
                <div>
                  <div className="client-request-meta">
                    <span className="client-request-customer">
                      <i className="fa-solid fa-building" aria-hidden="true" /> {r.customer?.name}
                    </span>
                    <span>#{r.id}</span>
                    <span>{new Date(r.created_at).toLocaleString()}</span>
                  </div>
                  <h3 className="client-request-title">{r.title}</h3>
                </div>
                <div className="client-request-badges">
                  <span className={`badge task-type-${slug(r.task_type)}`}>{r.task_type}</span>
                  <span className={`badge priority-${slug(r.priority)}`}>{r.priority}</span>
                </div>
              </header>

              {r.description && <p className="client-request-desc">{r.description}</p>}

              <div className="client-request-details">
                <span>
                  <i className="fa-solid fa-user" aria-hidden="true" /> {r.requester_name}
                  {r.requester_email && <> · <a href={`mailto:${r.requester_email}`}>{r.requester_email}</a></>}
                  {r.requester_phone && <> · {r.requester_phone}</>}
                </span>
                {r.page_url && (
                  <span>
                    <i className="fa-solid fa-link" aria-hidden="true" /> {r.page_url}
                  </span>
                )}
              </div>

              {r.attachments?.length > 0 && (
                <div className="attachment-list">
                  {r.attachments.map((a) => (
                    <div key={a.id} className="attachment-item">
                      <i className={`fa-solid ${attachmentIcon(a.mime_type)}`} aria-hidden="true" />
                      <span className="attachment-name" onClick={() => openRequestAttachment(r.id, a)}>
                        {a.original_name}
                      </span>
                      <span className="attachment-size">{formatFileSize(a.size)}</span>
                    </div>
                  ))}
                </div>
              )}

              <footer className="client-request-foot">
                {r.status === 'Pending' && (
                  <>
                    <button type="button" className="btn-table-action" onClick={() => openReject(r)}>
                      <i className="fa-solid fa-ban" aria-hidden="true" /> Reject
                    </button>
                    <button type="button" className="btn-primary-add" onClick={() => openAccept(r)}>
                      <i className="fa-solid fa-check" aria-hidden="true" /> Accept as Task
                    </button>
                  </>
                )}
                {r.status === 'Accepted' && (
                  <span className="client-request-outcome accepted">
                    <i className="fa-solid fa-circle-check" aria-hidden="true" />
                    {r.task ? (
                      <>
                        Task #{r.task.id} · {r.task.assigned_staff?.name ?? 'Unassigned'} ·{' '}
                        <span className={`badge status-${slug(r.task.status)}`}>{r.task.status}</span>
                      </>
                    ) : (
                      'Accepted (task deleted)'
                    )}
                    {r.reviewer && <span className="client-request-reviewer">by {r.reviewer.name}</span>}
                  </span>
                )}
                {r.status === 'Rejected' && (
                  <span className="client-request-outcome rejected">
                    <i className="fa-solid fa-circle-xmark" aria-hidden="true" /> Rejected: {r.rejection_reason}
                    {r.reviewer && <span className="client-request-reviewer">by {r.reviewer.name}</span>}
                  </span>
                )}
              </footer>
            </article>
          ))}
        </div>
      )}

      <Modal
        isOpen={Boolean(accepting)}
        onClose={() => setAccepting(null)}
        title="Accept as Task"
        subtitle={accepting ? `From ${accepting.customer?.name} -- adjust anything before it becomes a task.` : ''}
        size="md"
      >
        {acceptForm && (
          <form className="task-form-modern" onSubmit={submitAccept}>
            {modalError && (
              <div className="alert-error">
                <i className="fa-solid fa-triangle-exclamation" aria-hidden="true" /> {modalError}
              </div>
            )}
            <div className="form-field">
              <label htmlFor="cr_title">Task Title *</label>
              <input id="cr_title" value={acceptForm.title} onChange={(e) => setField('title', e.target.value)} required />
            </div>
            <div className="form-grid-2col">
              <div className="form-field">
                <label htmlFor="cr_type">Task Type</label>
                <select id="cr_type" value={acceptForm.task_type} onChange={(e) => setField('task_type', e.target.value)}>
                  {TASK_TYPES.map((t) => <option key={t} value={t}>{t}</option>)}
                </select>
              </div>
              <div className="form-field">
                <label htmlFor="cr_priority">Priority</label>
                <select id="cr_priority" value={acceptForm.priority} onChange={(e) => setField('priority', e.target.value)}>
                  {PRIORITIES.map((p) => <option key={p} value={p}>{p}</option>)}
                </select>
              </div>
            </div>
            <StaffPicker
              staff={staff}
              value={acceptForm.assigned_staff_id}
              onChange={(id) => setField('assigned_staff_id', id)}
              label="Assign Developer (optional)"
              allowUnassigned
            />
            <div className="form-grid-2col">
              <div className="form-field">
                <label htmlFor="cr_estimate">Estimate (minutes)</label>
                <input
                  id="cr_estimate"
                  type="number"
                  min="0"
                  value={acceptForm.estimated_minutes}
                  onChange={(e) => setField('estimated_minutes', e.target.value)}
                />
              </div>
              <div className="form-field">
                <label htmlFor="cr_due">Due Date</label>
                <input id="cr_due" type="date" value={acceptForm.due_date} onChange={(e) => setField('due_date', e.target.value)} />
              </div>
            </div>
            <div className="form-field">
              <label htmlFor="cr_desc">Description</label>
              <textarea id="cr_desc" rows={5} value={acceptForm.description} onChange={(e) => setField('description', e.target.value)} />
            </div>
            <div className="modal-form-actions">
              <button type="button" className="btn-modal-cancel" onClick={() => setAccepting(null)}>Cancel</button>
              <button type="submit" className="btn-modal-submit" disabled={saving}>
                <i className="fa-solid fa-check" aria-hidden="true" /> {saving ? 'Creating…' : 'Create Task'}
              </button>
            </div>
          </form>
        )}
      </Modal>

      <Modal
        isOpen={Boolean(rejecting)}
        onClose={() => setRejecting(null)}
        title="Reject Request"
        subtitle="The client will see this reason in their help desk."
        size="sm"
      >
        <form className="task-form-modern" onSubmit={submitReject}>
          {modalError && (
            <div className="alert-error">
              <i className="fa-solid fa-triangle-exclamation" aria-hidden="true" /> {modalError}
            </div>
          )}
          <div className="form-field">
            <label htmlFor="cr_reason">Reason *</label>
            <textarea id="cr_reason" rows={4} value={rejectReason} onChange={(e) => setRejectReason(e.target.value)} required />
          </div>
          <div className="modal-form-actions">
            <button type="button" className="btn-modal-cancel" onClick={() => setRejecting(null)}>Cancel</button>
            <button type="submit" className="btn-modal-submit btn-modal-danger" disabled={saving || !rejectReason.trim()}>
              <i className="fa-solid fa-ban" aria-hidden="true" /> {saving ? 'Rejecting…' : 'Reject'}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  )
}
