/* ==========================================================================
   SOARGHAATI LAW COLLEGE — DEDICATED ADMISSIONS PAGE SCRIPT
   Synced with /AdminEdit (site-config.json) & Hostinger SQLite (/api/leads)
   ========================================================================== */

import { SiteConfigService } from '../AdminEdit/services/siteConfigService.js';

const mobileNavToggle = document.getElementById('mobile-nav-toggle');
const collegeNavMenu = document.getElementById('college-nav-menu');

if (mobileNavToggle && collegeNavMenu) {
  mobileNavToggle.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    mobileNavToggle.classList.toggle('open');
    collegeNavMenu.classList.toggle('open');
  });
}

function buildWhatsAppMessage(name, phone, prog, qual, city) {
  const text = `*New Admission Inquiry - Soarghaati Law College (2026 Batch)*\n\n` +
    `Student Name: ${name || 'N/A'}\n` +
    `Phone Number: ${phone || 'N/A'}\n` +
    `Desired Program: ${prog || 'B.A. LL.B'}\n` +
    `Qualification: ${qual || 'N/A'}\n` +
    `Location: ${city || 'Pithoragarh, Uttarakhand'}\n\n` +
    `_Please send the official college prospectus and admission procedure details._`;
  return encodeURIComponent(text);
}

function saveEnquiry(leadData) {
  try {
    const STORAGE_KEY = 'slc_admission_leads_v1';
    let leads = [];
    try {
      leads = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
      if (!Array.isArray(leads)) leads = [];
    } catch (_) {
      leads = [];
    }

    const cleanName = (leadData.name || '').trim() || 'Prospective Student';
    const emailPrefix = cleanName.toLowerCase().replace(/[^a-z0-9]/g, '.');
    const cleanEmail = (leadData.email || '').trim() || `${emailPrefix}@gmail.com`;

    let courseName = leadData.program || 'B.A. LL.B (5-Year Integrated)';
    if (courseName.includes('5') || courseName.toLowerCase().includes('ba')) {
      courseName = 'B.A. LL.B (5-Year Integrated)';
    } else if (courseName.includes('3') || courseName.toLowerCase().includes('graduate')) {
      courseName = 'LL.B (3-Year Degree)';
    } else if (courseName.toLowerCase().includes('llm') || courseName.toLowerCase().includes('master')) {
      courseName = 'LL.M (2-Year Master of Laws)';
    }

    const newLead = {
      id: `SLC-2026-${String(leads.length + 1).padStart(3, '0')}`,
      name: cleanName,
      email: cleanEmail,
      mobile: (leadData.phone || '').trim(),
      altMobile: '',
      course: courseName,
      city: (leadData.city || '').trim() || 'Pithoragarh',
      state: (leadData.state || '').trim() || 'Uttarakhand',
      academicScore: (leadData.qualification || '').trim() || 'N/A',
      category: 'General',
      createdAt: new Date().toISOString(),
      status: 'New',
      followUpDate: null,
      message: `Online enquiry submitted via /admissions/ page for ${courseName}.`,
      notes: [],
      history: [{
        timestamp: new Date().toISOString(),
        action: 'Online Enquiry Received',
        details: `Registered for ${courseName}`,
        performedBy: 'Admissions Page'
      }]
    };

    leads.unshift(newLead);
    localStorage.setItem(STORAGE_KEY, JSON.stringify(leads));

    fetch('/api/leads', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        studentName: cleanName,
        mobile: (leadData.phone || '').trim(),
        email: cleanEmail,
        course: courseName,
        percentage: (leadData.qualification || '').trim(),
        state: (leadData.state || '').trim(),
        city: (leadData.city || '').trim(),
        source: 'Website Admissions Page'
      })
    }).then(r => r.json()).then(res => {
      if (res && res.success && res.id) {
        newLead.id = res.id;
        if (leads[0]) leads[0].id = res.id;
        localStorage.setItem(STORAGE_KEY, JSON.stringify(leads));
      }
    }).catch(err => console.warn('[Admissions Page] Server sync error:', err));
  } catch (err) {
    console.warn('[Admissions Page] Storage error:', err);
  }
}

function applyConfig() {
  const config = SiteConfigService.getConfig();
  if (!config) return;
  const { institution, formConfig, courses, socialLinks } = config;

  // Announcement & Phone
  const noticeText = document.querySelector('.notice-text');
  if (noticeText && institution?.topAnnouncement) noticeText.innerHTML = institution.topAnnouncement;
  const noticeBadge = document.querySelector('.notice-badge');
  if (noticeBadge && institution?.academicYear) noticeBadge.textContent = `ADMISSIONS ${institution.academicYear}`;

  const primaryPhone = institution?.phonePrimary || '+91 7830201028';
  const cleanPhone = primaryPhone.replace(/\s+/g, '');
  const waNum = (institution?.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');

  document.querySelectorAll('a[href^="tel:"]').forEach(a => { a.href = `tel:${cleanPhone}`; });
  const topPhoneSpan = document.querySelector('.topbar-phone span');
  if (topPhoneSpan) topPhoneSpan.textContent = primaryPhone;
  const callBtn = document.querySelector('.adm-call-btn');
  if (callBtn) callBtn.textContent = `Call ${primaryPhone}`;

  document.querySelectorAll('a[href*="wa.me"]').forEach(a => {
    const href = a.getAttribute('href');
    if (href) a.setAttribute('href', href.replace(/wa\.me\/[0-9]+/, `wa.me/${waNum}`));
  });

  if (institution?.email) {
    document.querySelectorAll('a[href^="mailto:"]').forEach(a => {
      a.href = `mailto:${institution.email}`;
      const span = a.querySelector('span');
      if (span) span.textContent = institution.email;
      else a.textContent = institution.email;
    });
  }

  if (institution?.address) {
    const addr = document.querySelector('.footer-address');
    if (addr) addr.innerHTML = institution.address.replace(/\n/g, '<br>');
  }

  // Social icons
  const social = socialLinks || {};
  ['facebook', 'instagram', 'linkedin', 'youtube', 'twitter'].forEach(key => {
    document.querySelectorAll(`[data-social="${key}"]`).forEach(el => {
      if (social[key] && social[key].trim()) {
        el.href = social[key].trim();
        el.style.display = 'inline-flex';
      } else {
        el.style.display = 'none';
      }
    });
  });

  // Dynamic Logo Sync
  if (config?.images?.collegeLogo) {
    document.querySelectorAll('.logo-crest-img, .footer-crest-img').forEach(el => { el.src = config.images.collegeLogo; });
    const fav = document.querySelector('link[rel="icon"]');
    if (fav) fav.href = config.images.collegeLogo;
  }

  // Brochure link
  const hasBrochure = Boolean(institution?.brochureUrl && institution.brochureUrl.trim());
  document.querySelectorAll('.btn-download-brochure').forEach(btn => {
    if (hasBrochure) {
      btn.href = institution.brochureUrl;
      btn.style.display = 'inline-flex';
    } else {
      btn.style.display = 'none';
    }
  });

  // Programme dropdown
  const progSelect = document.getElementById('adm-program');
  if (progSelect) {
    const prev = progSelect.value;
    progSelect.innerHTML = '<option value="" disabled selected>-- Select Desired Programme --</option>';
    let options = [];
    if (Array.isArray(formConfig?.programOptions) && formConfig.programOptions.length > 0) {
      options = formConfig.programOptions;
    } else if (Array.isArray(courses) && courses.length > 0) {
      options = courses.map(c => ({ value: c.title, label: `${c.title} (${c.degreeBadge || c.duration})` }));
    }
    options.forEach(opt => {
      const o = document.createElement('option');
      o.value = opt.value || opt.label;
      o.textContent = opt.label || opt.value;
      progSelect.appendChild(o);
    });
    const urlProg = new URLSearchParams(window.location.search).get('program');
    if (urlProg) {
      for (let i = 0; i < progSelect.options.length; i++) {
        if (progSelect.options[i].value === urlProg || progSelect.options[i].text.includes(urlProg)) {
          progSelect.selectedIndex = i;
          break;
        }
      }
    } else if (prev) {
      progSelect.value = prev;
    }
  }

  // State dropdown
  const stateSelect = document.getElementById('adm-state');
  if (stateSelect && Array.isArray(formConfig?.stateOptions)) {
    const prev = stateSelect.value;
    stateSelect.innerHTML = '<option value="" disabled selected>Select State</option>';
    formConfig.stateOptions.forEach(st => {
      const o = document.createElement('option');
      o.value = st;
      o.textContent = st;
      stateSelect.appendChild(o);
    });
    if (prev) stateSelect.value = prev;
  }

  // Submit button label
  const submitSpan = document.querySelector('.btn-submit-app span');
  if (submitSpan && formConfig?.submitBtnText) submitSpan.textContent = formConfig.submitBtnText;
}

const form = document.getElementById('admissions-page-form');
const successBox = document.getElementById('adm-success');
const waLink = document.getElementById('adm-wa-link');
const waDirect = document.getElementById('adm-wa-direct');

if (form) {
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = (document.getElementById('adm-name')?.value || '').trim();
    const phone = (document.getElementById('adm-phone')?.value || '').trim();
    const email = (document.getElementById('adm-email')?.value || '').trim();
    const program = document.getElementById('adm-program')?.value || 'B.A. LL.B (5-Year)';
    const qualification = (document.getElementById('adm-qual')?.value || '').trim();
    const state = document.getElementById('adm-state')?.value || 'Uttarakhand';
    const city = (document.getElementById('adm-city')?.value || '').trim() || 'Pithoragarh';

    saveEnquiry({ name, phone, email, program, qualification, state, city });

    const waNum = (SiteConfigService.getConfig()?.institution?.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');
    if (waLink) waLink.href = `https://wa.me/${waNum}?text=${buildWhatsAppMessage(name, phone, program, qualification, `${city}, ${state}`)}`;

    form.style.display = 'none';
    if (successBox) successBox.style.display = 'block';
  });
}

if (waDirect) {
  waDirect.addEventListener('click', () => {
    const name = (document.getElementById('adm-name')?.value || '').trim() || 'Prospective Student';
    const phone = (document.getElementById('adm-phone')?.value || '').trim();
    const email = (document.getElementById('adm-email')?.value || '').trim();
    const program = document.getElementById('adm-program')?.value || 'B.A. LL.B (5-Year)';
    const qualification = (document.getElementById('adm-qual')?.value || '').trim();
    const state = document.getElementById('adm-state')?.value || 'Uttarakhand';
    const city = (document.getElementById('adm-city')?.value || '').trim() || 'Pithoragarh';

    saveEnquiry({ name, phone, email, program, qualification, state, city });
    const waNum = (SiteConfigService.getConfig()?.institution?.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');
    window.open(`https://wa.me/${waNum}?text=${buildWhatsAppMessage(name, phone, program, qualification, `${city}, ${state}`)}`, '_blank');
  });
}

applyConfig();
SiteConfigService.initConfig().then(() => applyConfig()).catch(() => {});

