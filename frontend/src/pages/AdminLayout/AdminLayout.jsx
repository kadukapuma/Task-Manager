import { useCallback, useEffect, useState } from 'react'
import { Outlet, useLocation } from 'react-router-dom'
import api from '../../api/client'
import SideNavBar from '../../components/SideNavBar/SideNavBar'
import HeaderBar from '../../components/HeaderBar/HeaderBar'
import './AdminLayout.css'

const links = [
  { to: '/admin/announcements', label: 'Announcements', icon: 'fa-bullhorn' },
  { to: '/admin', label: 'Dashboard', end: true, icon: 'fa-gauge-high' },
  { to: '/admin/tasks', label: 'Tasks Management', icon: 'fa-list-check' },
  { to: '/admin/staff-work', label: 'Staff Performance', icon: 'fa-people-arrows' },
  { to: '/admin/assign', label: 'Assign Tasks', icon: 'fa-user-check' },
  { to: '/admin/client-requests', label: 'Client Requests', icon: 'fa-inbox' },
  { to: '/admin/deleted-tasks', label: 'Deleted Tasks', icon: 'fa-trash-can' },
  { to: '/admin/customers', label: 'Customers', icon: 'fa-address-book' },
  { to: '/admin/users', label: 'Team & Staff', icon: 'fa-users' },
  // { to: '/admin/change-password', label: 'Security Settings', icon: 'fa-key' },
]

const titleMap = {
  '/admin/announcements': { title: 'Announcements', subtitle: 'Publish customer updates through Beebo' },
  '/admin': { title: 'Executive Overview', subtitle: 'Live activity and operational metrics' },
  '/admin/tasks': { title: 'Tasks Management', subtitle: 'View, filter, create, and assign tasks' },
  '/admin/staff-work': { title: 'Staff Performance', subtitle: 'Tasks done, hours logged, and efficiency by team member -- today, this week, or this month' },
  '/admin/assign': { title: 'Assign Tasks', subtitle: 'Hand off open tasks to a staff member' },
  '/admin/client-requests': { title: 'Client Requests', subtitle: 'Help-desk requests from client sites -- accept them as tasks or reject with a reason' },
  '/admin/deleted-tasks': { title: 'Deleted Tasks', subtitle: 'Review deleted tasks -- restore them or delete permanently' },
  '/admin/customers': { title: 'Customer Directory', subtitle: 'Client relationships and contact records' },
  '/admin/users': { title: 'Team Directory', subtitle: 'Manage staff accounts, roles, and credentials' },
  '/admin/change-password': { title: 'Account Security', subtitle: 'Update your personal administrative password' },
}

export default function AdminLayout() {
  const location = useLocation()
  const [navOpen, setNavOpen] = useState(false)

  const [pendingRequests, setPendingRequests] = useState(0)

  useEffect(() => setNavOpen(false), [location.pathname])

  const refreshPendingRequests = useCallback(() => {
    api
      .get('/client-requests/pending-count')
      .then(({ data }) => setPendingRequests(data.data.count))
      .catch(() => {})
  }, [])

  // Re-check on navigation and once a minute so new client requests show up
  // in the sidebar badge without a reload.
  useEffect(refreshPendingRequests, [location.pathname, refreshPendingRequests])
  useEffect(() => {
    const id = setInterval(refreshPendingRequests, 60000)
    return () => clearInterval(id)
  }, [refreshPendingRequests])

  const navLinks = links.map((link) =>
    link.to === '/admin/client-requests' ? { ...link, badge: pendingRequests } : link,
  )

  const currentMeta = titleMap[location.pathname] || { title: 'Admin Portal', subtitle: '' }

  return (
    <div className="app-layout-wrapper">
      <SideNavBar links={navLinks} title="Admin Navigation" isOpen={navOpen} onClose={() => setNavOpen(false)} />
      <div className="app-main-content">
        <HeaderBar title={currentMeta.title} subtitle={currentMeta.subtitle} onMenuClick={() => setNavOpen(true)} />
        <main className="app-page-body">
          <Outlet context={{ refreshPendingRequests }} />
        </main>
      </div>
    </div>
  )
}
