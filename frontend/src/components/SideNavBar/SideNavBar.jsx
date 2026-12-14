import { useEffect, useState } from 'react'
import { NavLink } from 'react-router-dom'
import { useAuth } from '../../context/AuthContext'
import { useTheme } from '../../context/ThemeContext'
import Modal from '../Modal/Modal'
import logo from '../../assets/taskflow-logo.png'
import './SideNavBar.css'

export default function SideNavBar({ links = [], title = 'Management', isOpen = false, onClose }) {
  const { user, logout } = useAuth()
  const { theme, toggleTheme } = useTheme()
  const [showLogoutConfirm, setShowLogoutConfirm] = useState(false)
  // Desktop-only collapse (icon rail) -- remembered across visits, separate
  // from the mobile open/close overlay which `isOpen`/`onClose` handle.
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return localStorage.getItem('sidenav-collapsed') === 'true'
    } catch {
      return false
    }
  })

  useEffect(() => {
    try {
      localStorage.setItem('sidenav-collapsed', String(collapsed))
    } catch {
      // ignore (private browsing, storage disabled, etc.)
    }
  }, [collapsed])

  const initials = user?.name
    ? user.name
        .split(' ')
        .map((n) => n[0])
        .join('')
        .toUpperCase()
        .slice(0, 2)
    : 'U'

  return (
    <>
      <div className={`sidenav-backdrop ${isOpen ? 'show' : ''}`} onClick={onClose} />

      <aside className={`sidenav-container ${isOpen ? 'open' : ''} ${collapsed ? 'collapsed' : ''}`}>
        <div className="sidenav-header">
          <div className="sidenav-logo-icon">
            <img src={logo} alt="" />
          </div>
          <div className="sidenav-brand-text">
            <span className="sidenav-brand-name">TaskFlow</span>
            <span className="sidenav-brand-sub">{user?.role === 'admin' ? 'Admin Portal' : 'Staff Portal'}</span>
          </div>
          <button
            type="button"
            className="sidenav-collapse-btn"
            onClick={() => setCollapsed((c) => !c)}
            aria-label={collapsed ? 'Expand menu' : 'Collapse menu'}
            title={collapsed ? 'Expand menu' : 'Collapse menu'}
          >
            <i className={`fa-solid ${collapsed ? 'fa-angles-right' : 'fa-angles-left'}`} aria-hidden="true" />
          </button>
          <button type="button" className="sidenav-close-btn" onClick={onClose} aria-label="Close menu">
            <i className="fa-solid fa-xmark" aria-hidden="true" />
          </button>
        </div>

        <nav className="sidenav-nav">
          <div className="sidenav-section-title">{title}</div>
          {links.map((link) => (
            <NavLink
              key={link.to}
              to={link.to}
              end={link.end}
              onClick={onClose}
              title={collapsed ? link.label : undefined}
              className={({ isActive }) => `sidenav-link ${isActive ? 'active' : ''}`}
            >
              <i className={`fa-solid ${link.icon}`} aria-hidden="true" />
              <span>{link.label}</span>
              {link.badge > 0 && (
                <span className="sidenav-link-badge" aria-label={`${link.badge} pending`}>
                  {link.badge > 99 ? '99+' : link.badge}
                </span>
              )}
            </NavLink>
          ))}
        </nav>

        <div className="sidenav-footer">
          <button type="button" className="sidenav-theme-btn" onClick={toggleTheme}>
            <i className={`fa-solid ${theme === 'dark' ? 'fa-sun' : 'fa-moon'}`} aria-hidden="true" />
            <span>{theme === 'dark' ? 'Light Mode' : 'Dark Mode'}</span>
          </button>

          <div className="sidenav-user-card">
            <div className="sidenav-user-info">
              <div className="sidenav-avatar">{initials}</div>
              <div className="sidenav-user-details">
                <span className="sidenav-user-name" title={user?.name}>
                  {user?.name}
                </span>
                <span className="sidenav-user-role">
                  <span className={`badge ${user?.role === 'admin' ? 'role-admin' : 'role-staff'}`}>
                    {user?.role}
                  </span>
                </span>
              </div>
            </div>
            <button
              type="button"
              className="sidenav-logout-btn"
              onClick={() => setShowLogoutConfirm(true)}
              title="Log out"
              aria-label="Log out"
            >
              <i className="fa-solid fa-right-from-bracket" aria-hidden="true" />
            </button>
          </div>
        </div>
      </aside>

      <Modal
        isOpen={showLogoutConfirm}
        onClose={() => setShowLogoutConfirm(false)}
        title="Log out?"
        subtitle="You'll need to sign in again to continue."
        size="sm"
      >
        <div className="modal-form-actions">
          <button type="button" className="btn-modal-cancel" onClick={() => setShowLogoutConfirm(false)}>
            Cancel
          </button>
          <button type="button" className="btn-modal-submit btn-modal-danger" onClick={logout}>
            <i className="fa-solid fa-right-from-bracket" aria-hidden="true" /> Log Out
          </button>
        </div>
      </Modal>
    </>
  )
}
