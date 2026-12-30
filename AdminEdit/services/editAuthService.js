/**
 * ==============================================================================
 * ADMIN EDIT AUTH SERVICE — Real Server-Side Session Authentication
 * ==============================================================================
 * ZERO hardcoded passwords in browser JavaScript!
 * All authentication, bcrypt password checks, rate limiting, and password
 * changes are enforced strictly server-side by /api/auth.
 * ==============================================================================
 */

const EDIT_SESSION_KEY = 'slc_admin_edit_session';
const EDIT_USER_KEY = 'slc_admin_edit_profile';

export class EditAuthService {
  static async initCredentials() {
    // Handled server-side in /api/auth
  }

  static getToken() {
    try {
      return sessionStorage.getItem(EDIT_SESSION_KEY) || localStorage.getItem(EDIT_SESSION_KEY) || '';
    } catch {
      return '';
    }
  }

  static getAuthHeaders(extra = {}) {
    const token = this.getToken();
    const headers = { ...extra };
    if (token) {
      headers['Authorization'] = `Bearer ${token}`;
    }
    return headers;
  }

  static isAuthenticated() {
    return Boolean(this.getToken() && this.getCurrentUser());
  }

  /**
   * Verify current session against the real backend server
   */
  static async verifySessionWithServer() {
    try {
      const res = await fetch('/api/auth?action=check', {
        method: 'GET',
        credentials: 'include',
        headers: this.getAuthHeaders()
      });
      if (!res.ok) {
        this.clearLocalSession();
        return false;
      }
      const json = await res.json();
      return Boolean(json && json.authenticated);
    } catch {
      return this.isAuthenticated();
    }
  }

  static getCurrentUser() {
    try {
      const raw = sessionStorage.getItem(EDIT_USER_KEY) || localStorage.getItem(EDIT_USER_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  }

  static clearLocalSession() {
    sessionStorage.removeItem(EDIT_SESSION_KEY);
    sessionStorage.removeItem(EDIT_USER_KEY);
    localStorage.removeItem(EDIT_SESSION_KEY);
    localStorage.removeItem(EDIT_USER_KEY);
  }

  /**
   * Authenticate against real PHP server (/api/auth?action=login)
   */
  static async login(email, password, rememberMe = false) {
    const cleanEmail = (email || '').trim().toLowerCase();
    const cleanPass = (password || '').trim();

    if (!cleanEmail || !cleanPass) {
      return { success: false, error: 'Please enter both administrator email and password.' };
    }

    try {
      const res = await fetch('/api/auth?action=login', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email: cleanEmail, password: cleanPass, remember: Boolean(rememberMe) })
      });
      const json = await res.json().catch(() => ({}));

      if (!res.ok || !json.success || !json.token) {
        return { success: false, error: json.error || 'Incorrect administrator email or password.' };
      }

      this.clearLocalSession();
      const storage = rememberMe ? localStorage : sessionStorage;
      storage.setItem(EDIT_SESSION_KEY, json.token);
      storage.setItem(EDIT_USER_KEY, JSON.stringify(json.user));

      return { success: true, user: json.user };
    } catch {
      return { success: false, error: 'Unable to reach authentication server. Please try again.' };
    }
  }

  /**
   * Sign out locally and revoke session server-side
   */
  static logout() {
    const headers = this.getAuthHeaders({ 'Content-Type': 'application/json' });
    this.clearLocalSession();
    try {
      fetch('/api/auth?action=logout', {
        method: 'POST',
        credentials: 'include',
        headers,
        body: JSON.stringify({ action: 'logout' })
      }).catch(() => {});
    } catch {}
  }

  /**
   * Change administrator password permanently on the server (bcrypt)
   */
  static async changePassword(currentPassword, newPassword) {
    if (!newPassword || newPassword.length < 8) {
      return { success: false, error: 'New password must be at least 8 characters long.' };
    }

    try {
      const res = await fetch('/api/auth?action=change-password', {
        method: 'POST',
        credentials: 'include',
        headers: this.getAuthHeaders({ 'Content-Type': 'application/json' }),
        body: JSON.stringify({ currentPassword, newPassword })
      });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.success) {
        return { success: false, error: json.error || 'Failed to update password.' };
      }
      if (json.token) {
        const useLocal = Boolean(localStorage.getItem(EDIT_SESSION_KEY));
        const storage = useLocal ? localStorage : sessionStorage;
        storage.setItem(EDIT_SESSION_KEY, json.token);
      }
      return { success: true, message: json.message || 'Administrator password updated securely.' };
    } catch {
      return { success: false, error: 'Network error updating password.' };
    }
  }
}
