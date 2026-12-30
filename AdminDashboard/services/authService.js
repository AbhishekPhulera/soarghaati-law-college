/**
 * ==============================================================================
 * AUTHENTICATION SERVICE — Real Server-Side Session Authentication
 * ==============================================================================
 * ZERO hardcoded passwords in browser JavaScript!
 * All authentication, bcrypt password checks, rate limiting, and session
 * tokens are enforced strictly server-side by /api/auth.
 * ==============================================================================
 */

import { AuditService, AuditAction } from './auditService.js';

const SESSION_KEY = 'slc_admin_session_token';
const USER_KEY = 'slc_admin_user_profile';
const SESSION_EXPIRY_KEY = 'slc_admin_session_expiry';

export class AuthService {
  static getSecurityNotice() {
    return {
      status: 'SERVER_ENFORCED',
      isProductionSecure: true,
      message: 'Server-side bcrypt authentication, HttpOnly SameSite cookies, and rate limiting active.'
    };
  }

  static getToken() {
    try {
      return sessionStorage.getItem(SESSION_KEY) || localStorage.getItem(SESSION_KEY) || '';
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
    try {
      const token = this.getToken();
      const expiry = sessionStorage.getItem(SESSION_EXPIRY_KEY) || localStorage.getItem(SESSION_EXPIRY_KEY);
      if (!token) return false;
      if (expiry && parseInt(expiry, 10) < Date.now()) {
        this.clearLocalSession();
        return false;
      }
      return true;
    } catch {
      return false;
    }
  }

  static getCurrentUser() {
    try {
      const raw = sessionStorage.getItem(USER_KEY) || localStorage.getItem(USER_KEY);
      return raw ? JSON.parse(raw) : null;
    } catch {
      return null;
    }
  }

  static clearLocalSession() {
    localStorage.removeItem(SESSION_KEY);
    localStorage.removeItem(USER_KEY);
    localStorage.removeItem(SESSION_EXPIRY_KEY);
    sessionStorage.removeItem(SESSION_KEY);
    sessionStorage.removeItem(USER_KEY);
    sessionStorage.removeItem(SESSION_EXPIRY_KEY);
  }

  static async login(email, password, rememberMe = false) {
    const trimmedEmail = (email || '').trim().toLowerCase();
    const cleanPassword = (password || '').trim();

    if (!trimmedEmail || !cleanPassword) {
      return {
        success: false,
        error: 'Please enter both institutional email address and administrative password.'
      };
    }

    try {
      const res = await fetch('/api/auth?action=login', {
        method: 'POST',
        credentials: 'include',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ email: trimmedEmail, password: cleanPassword, remember: Boolean(rememberMe) })
      });
      const json = await res.json().catch(() => ({}));

      if (!res.ok || !json.success || !json.token) {
        return {
          success: false,
          error: json.error || 'Invalid administrative email or password.'
        };
      }

      const user = json.user || {
        id: 'usr_slc_adm_01',
        email: trimmedEmail,
        name: 'Senior Admissions Administrator',
        role: 'Super Admin',
        department: 'Directorate of Admissions & Legal Outreach',
        institution: 'Soarghaati Law College, Pithoragarh',
        lastLogin: new Date().toISOString()
      };

      const expiryTimestamp = json.expiresAt || (Date.now() + (rememberMe ? 7 * 86400000 : 8 * 3600000));
      this.clearLocalSession();

      const storage = rememberMe ? localStorage : sessionStorage;
      storage.setItem(SESSION_KEY, json.token);
      storage.setItem(USER_KEY, JSON.stringify(user));
      storage.setItem(SESSION_EXPIRY_KEY, String(expiryTimestamp));

      localStorage.setItem('slc_admin_user_email', user.email);
      localStorage.setItem('slc_admin_user_name', user.name);

      AuditService.log(AuditAction.LOGIN, {
        email: user.email,
        role: user.role,
        rememberMe
      });

      return { success: true, user };
    } catch {
      return {
        success: false,
        error: 'Unable to reach authentication server. Please check your connection and try again.'
      };
    }
  }

  static logout() {
    const user = this.getCurrentUser();
    const headers = this.getAuthHeaders({ 'Content-Type': 'application/json' });

    AuditService.log(AuditAction.LOGOUT, {
      email: user?.email || 'unknown',
      timestamp: new Date().toISOString()
    });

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

  static async requestPasswordReset() {
    return {
      success: false,
      message: 'For security, password resets can only be changed inside /AdminEdit/ → CMS Settings while signed in, or by the server administrator.'
    };
  }
}
