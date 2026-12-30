/* ==========================================================================
   SOARGHAATI LAW COLLEGE • OFFICIAL WEBSITE SCRIPT
   Pithoragarh, Uttarakhand | Established 2026
   Clean Static Layout, Dynamic CMS Sync & Live Leads Integration
   ========================================================================== */

import { SiteConfigService } from './AdminEdit/services/siteConfigService.js';

/* ==========================================================================
   DIRECT ADMISSIONS FORM & WHATSAPP INTEGRATION
   ========================================================================== */

const admissionForm = document.getElementById('college-admission-form');
const successBanner = document.getElementById('form-success-banner');
const successWaLink = document.getElementById('success-wa-link');
const btnWaDirectSend = document.getElementById('btn-wa-direct-send');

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

/* ==========================================================================
   ADMISSION ENQUIRY STORAGE (Direct integration with Hostinger SQLite /api/leads)
   ========================================================================== */

function saveEnquiryToDashboard(leadData) {
  try {
    const STORAGE_KEY = 'slc_admission_leads_v1';
    let leads = [];
    const stored = localStorage.getItem(STORAGE_KEY);
    if (stored) {
      try {
        leads = JSON.parse(stored);
      } catch (e) {
        leads = [];
      }
    }

    const count = leads.length + 1;
    const padded = String(count).padStart(3, '0');
    const newId = `SLC-2026-${padded}`;

    let courseName = leadData.program || 'B.A. LL.B (5-Year Integrated)';
    if (courseName.includes('5') || courseName.toLowerCase().includes('ba')) {
      courseName = 'B.A. LL.B (5-Year Integrated)';
    } else if (courseName.includes('3') || courseName.toLowerCase().includes('graduate')) {
      courseName = 'LL.B (3-Year Degree)';
    } else if (courseName.toLowerCase().includes('llm') || courseName.toLowerCase().includes('master')) {
      courseName = 'LL.M (2-Year Master of Laws)';
    }

    const cleanName = (leadData.name || '').trim() || 'Prospective Student';
    const emailPrefix = cleanName.toLowerCase().replace(/[^a-z0-9]/g, '.');
    const cleanEmail = (leadData.email || '').trim() || `${emailPrefix}@gmail.com`;

    const newLead = {
      id: newId,
      name: cleanName,
      email: cleanEmail,
      mobile: (leadData.phone || '').trim() || '9876543210',
      altMobile: '',
      course: courseName,
      city: (leadData.city || '').trim() || 'Pithoragarh',
      state: (leadData.state || '').trim() || 'Uttarakhand',
      academicScore: (leadData.qualification || '').trim() || 'Class XII / Graduate',
      category: 'General',
      createdAt: new Date().toISOString(),
      status: 'New',
      followUpDate: null,
      message: `Direct online admission enquiry submitted via college website for ${courseName}. Qualification: ${leadData.qualification || 'N/A'}. Location: ${leadData.city || 'Pithoragarh'}, ${leadData.state || 'Uttarakhand'}.`,
      notes: [
        {
          id: 'note-' + Date.now().toString(36),
          author: 'Website Admission Form',
          text: `Online lead submitted from ${leadData.city || 'Pithoragarh'}, ${leadData.state || 'Uttarakhand'}. Phone: +91 ${leadData.phone || 'N/A'}.`,
          createdAt: new Date().toISOString()
        }
      ],
      history: [
        {
          timestamp: new Date().toISOString(),
          action: 'Online Enquiry Received',
          details: `Candidate registered for ${courseName}`,
          performedBy: 'College Website Visitor'
        }
      ]
    };

    leads.unshift(newLead);
    localStorage.setItem(STORAGE_KEY, JSON.stringify(leads));

    // Persist directly to Hostinger Server Database (SQLite & JSON)
    try {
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
          source: 'Website Admission Form'
        })
      }).then(r => r.json()).then(res => {
        if (res && res.success && res.id) {
          newLead.id = res.id;
          if (leads[0]) leads[0].id = res.id;
          localStorage.setItem(STORAGE_KEY, JSON.stringify(leads));
        }
      }).catch(err => {
        console.warn('[Admissions Desk] Error saving lead to server database:', err);
      });
    } catch (netErr) {
      console.warn('[Admissions Desk] Server sync error:', netErr);
    }

    return newLead;
  } catch (err) {
    console.warn('[Admissions Desk] Error saving lead to storage:', err);
  }
}

if (admissionForm) {
  admissionForm.addEventListener('submit', (e) => {
    e.preventDefault();

    const name = (document.getElementById('student-name')?.value || '').trim();
    const phone = (document.getElementById('student-phone')?.value || '').trim();
    const email = (document.getElementById('student-email')?.value || '').trim();
    const prog = document.getElementById('student-program')?.value || 'B.A. LL.B (5-Year)';
    const qual = (document.getElementById('student-qualification')?.value || '').trim();
    const state = document.getElementById('student-state')?.value || 'Uttarakhand';
    const city = (document.getElementById('student-city')?.value || '').trim() || 'Pithoragarh';

    saveEnquiryToDashboard({ name, phone, email, program: prog, qualification: qual, city, state });

    const locationStr = city ? `${city}, ${state}` : state;
    const waMsg = buildWhatsAppMessage(name, phone, prog, qual, locationStr);
    const activeWa = (SiteConfigService.getConfig()?.institution?.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');
    const waUrl = `https://wa.me/${activeWa}?text=${waMsg}`;

    if (successWaLink) successWaLink.href = waUrl;

    admissionForm.style.display = 'none';
    if (successBanner) successBanner.style.display = 'block';
  });
}

if (btnWaDirectSend) {
  btnWaDirectSend.addEventListener('click', () => {
    const name = (document.getElementById('student-name')?.value || '').trim() || 'Prospective Student';
    const phone = (document.getElementById('student-phone')?.value || '').trim();
    const email = (document.getElementById('student-email')?.value || '').trim();
    const prog = document.getElementById('student-program')?.value || 'B.A. LL.B (5-Year)';
    const qual = (document.getElementById('student-qualification')?.value || '').trim();
    const state = document.getElementById('student-state')?.value || 'Uttarakhand';
    const city = (document.getElementById('student-city')?.value || '').trim() || 'Pithoragarh';

    saveEnquiryToDashboard({ name, phone, email, program: prog, qualification: qual, city, state });

    const locationStr = city ? `${city}, ${state}` : state;
    const waMsg = buildWhatsAppMessage(name, phone, prog, qual, locationStr);
    const activeWa = (SiteConfigService.getConfig()?.institution?.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');
    window.open(`https://wa.me/${activeWa}?text=${waMsg}`, '_blank');
  });
}

/* ==========================================================================
   MODAL DIALOG HANDLERS
   ========================================================================== */

const modalOverlay = document.getElementById('admission-modal');
const modalClose = document.getElementById('modal-close');
const modalForm = document.getElementById('modal-app-form');
const modalSuccess = document.getElementById('modal-success');
const modalWaRedirect = document.getElementById('modal-wa-redirect');

function bindModalButtons() {
  document.querySelectorAll('.open-modal-btn').forEach((btn) => {
    btn.onclick = (e) => {
      e.preventDefault();
      const prog = btn.getAttribute('data-program');
      if (prog) {
        const select = document.getElementById('m-prog');
        if (select) {
          let matched = false;
          for (let i = 0; i < select.options.length; i++) {
            if (select.options[i].value === prog || select.options[i].text.includes(prog)) {
              select.selectedIndex = i;
              matched = true;
              break;
            }
          }
          if (!matched) select.value = prog;
        }
      }
      if (modalForm) modalForm.style.display = 'block';
      if (modalSuccess) modalSuccess.style.display = 'none';
      if (modalOverlay) {
        modalOverlay.classList.add('open');
        modalOverlay.setAttribute('aria-hidden', 'false');
      }
    };
  });
}

bindModalButtons();

function closeModal() {
  if (modalOverlay) {
    modalOverlay.classList.remove('open');
    modalOverlay.setAttribute('aria-hidden', 'true');
  }
}

if (modalClose) {
  modalClose.addEventListener('click', closeModal);
}

if (modalOverlay) {
  modalOverlay.addEventListener('click', (e) => {
    if (e.target === modalOverlay) closeModal();
  });
}

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && modalOverlay?.classList.contains('open')) {
    closeModal();
  }
});

if (modalForm) {
  modalForm.addEventListener('submit', (e) => {
    e.preventDefault();
    const name = (document.getElementById('m-name')?.value || '').trim();
    const phone = (document.getElementById('m-phone')?.value || '').trim();
    const prog = document.getElementById('m-prog')?.value || 'B.A. LL.B (5-Year)';
    const qual = (document.getElementById('m-qual')?.value || '').trim();
    const state = document.getElementById('m-state')?.value || 'Uttarakhand';
    const city = (document.getElementById('m-city')?.value || '').trim() || 'Pithoragarh';

    saveEnquiryToDashboard({ name, phone, program: prog, qualification: qual, city, state });

    const locationStr = city ? `${city}, ${state}` : state;
    const waMsg = buildWhatsAppMessage(name, phone, prog, qual, locationStr);
    if (modalWaRedirect) {
      const activeWa = (SiteConfigService.getConfig()?.institution?.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');
      modalWaRedirect.href = `https://wa.me/${activeWa}?text=${waMsg}`;
    }

    modalForm.style.display = 'none';
    if (modalSuccess) modalSuccess.style.display = 'block';
  });
}

/* ==========================================================================
   NAVIGATION, SCROLL-SPY & MOBILE MENU
   ========================================================================== */

const mobileNavToggle = document.getElementById('mobile-nav-toggle');
const collegeNavMenu = document.getElementById('college-nav-menu');
const navItems = document.querySelectorAll('.college-nav-menu .nav-item');

if (mobileNavToggle && collegeNavMenu) {
  mobileNavToggle.addEventListener('click', (e) => {
    e.preventDefault();
    e.stopPropagation();
    mobileNavToggle.classList.toggle('open');
    collegeNavMenu.classList.toggle('open');
  });

  // Handle mobile clicks for dropdowns vs direct links
  const dropdownWrappers = collegeNavMenu.querySelectorAll('.nav-item-wrap.has-dropdown');
  dropdownWrappers.forEach((wrap) => {
    const parentLink = wrap.querySelector(':scope > a.nav-item');
    if (parentLink) {
      parentLink.addEventListener('click', (e) => {
        if (window.innerWidth <= 1024) {
          e.preventDefault();
          wrap.classList.toggle('open-mobile-dd');
        }
      });
    }
  });

  const directLinks = collegeNavMenu.querySelectorAll('.dropdown-link, .nav-item-wrap:not(.has-dropdown) a, .drawer-mobile-ctas a, .drawer-mobile-ctas button');
  directLinks.forEach((item) => {
    item.addEventListener('click', (e) => {
      mobileNavToggle.classList.remove('open');
      collegeNavMenu.classList.remove('open');
      if (window.innerWidth <= 768 && item.getAttribute('href') === '#admissions') {
        e.preventDefault();
        window.location.href = '/admissions/';
      }
    });
  });
}

// Scroll Spy to highlight active navigation link
const spySections = [
  { id: 'hero', nav: document.querySelector('.nav-item[href="#hero"]') },
  { id: 'about', nav: document.querySelector('.nav-item[href="#about"]') },
  { id: 'programs', nav: document.querySelector('.nav-item[href="#programs"]') },
  { id: 'admissions', nav: document.querySelector('.nav-item[href="#admissions"]') },
  { id: 'contact', nav: document.querySelector('.nav-item[href="#contact"]') }
];

window.addEventListener('scroll', () => {
  const scrollPos = window.scrollY + 180;

  for (let i = spySections.length - 1; i >= 0; i--) {
    const sec = document.getElementById(spySections[i].id);
    if (sec && sec.offsetTop <= scrollPos) {
      navItems.forEach((n) => n.classList.remove('active'));
      if (spySections[i].nav) {
        spySections[i].nav.classList.add('active');
      }
      break;
    }
  }
}, { passive: true });

/* ==========================================================================
   DYNAMIC CMS CONFIGURATION APPLICATOR (/AdminEdit SYNC)
   ========================================================================== */

const COURSE_IMAGE_MAP = {
  'ba-llb-5yr': '/images/hero-campus.jpg',
  'ba-llb': '/images/hero-campus.jpg',
  'llb-3yr': '/images/law-library.jpg',
  'llb': '/images/law-library.jpg',
  'llm-2yr': '/images/moot-court.jpg',
  'llm': '/images/moot-court.jpg'
};

const COURSE_ACCENT_MAP = ['gold', 'blue', 'indigo'];

function applySiteConfig() {
  const config = SiteConfigService.getConfig();
  if (!config) return;

  const { institution, formConfig, courses } = config;

  // 1. Notice / Announcement Strip & Academic Batch
  const announcementEl = document.querySelector('.notice-text');
  if (announcementEl && institution.topAnnouncement) {
    announcementEl.innerHTML = institution.topAnnouncement;
  }
  const noticeBadge = document.querySelector('.notice-badge');
  if (noticeBadge && institution.academicYear) {
    noticeBadge.textContent = `ADMISSIONS ${institution.academicYear}`;
  }

  // 2. Primary Helplines & WhatsApp numbers
  const primaryPhone = institution.phonePrimary || '+91 7830201028';
  const cleanPhone = primaryPhone.replace(/\s+/g, '');
  const waNum = (institution.whatsappNumber || '917830201028').replace(/[^0-9]/g, '');

  document.querySelectorAll('a[href^="tel:"]').forEach(link => {
    link.href = `tel:${cleanPhone}`;
  });

  const stripPhoneSpan = document.querySelector('.topbar-phone span');
  if (stripPhoneSpan) stripPhoneSpan.textContent = primaryPhone;

  const footerPhone = document.querySelector('.footer-contact-block a[href^="tel:"]');
  if (footerPhone) footerPhone.textContent = primaryPhone;

  const formNoticePhone = document.querySelector('.form-notice strong');
  if (formNoticePhone) formNoticePhone.textContent = primaryPhone;

  const ctaPhoneText = document.querySelector('.cta-helpline-num');
  if (ctaPhoneText) ctaPhoneText.textContent = primaryPhone;

  // WhatsApp links update
  document.querySelectorAll('a[href*="wa.me"]').forEach(link => {
    const curHref = link.getAttribute('href');
    if (curHref) {
      link.setAttribute('href', curHref.replace(/wa\.me\/[0-9]+/, `wa.me/${waNum}`));
    }
  });

  // Email links update
  if (institution.email) {
    document.querySelectorAll('a[href^="mailto:"]').forEach(link => {
      link.href = `mailto:${institution.email}`;
      const span = link.querySelector('span');
      if (span) {
        span.textContent = institution.email;
      } else if (!link.querySelector('svg')) {
        link.textContent = institution.email;
      }
    });
  }

  // Campus Address update
  if (institution.address) {
    const addrEl = document.querySelector('.footer-address');
    if (addrEl) {
      addrEl.innerHTML = institution.address.replace(/\n/g, '<br>');
    }
  }

  // 3. Social Media Links (Header + Footer)
  const social = config.socialLinks || {};
  const socialMap = [
    { selector: '[data-social="facebook"]', url: social.facebook },
    { selector: '[data-social="instagram"]', url: social.instagram },
    { selector: '[data-social="linkedin"]', url: social.linkedin },
    { selector: '[data-social="youtube"]', url: social.youtube },
    { selector: '[data-social="twitter"]', url: social.twitter }
  ];

  let visibleSocialCount = 0;
  socialMap.forEach(({ selector, url }) => {
    document.querySelectorAll(selector).forEach(link => {
      if (url && url.trim()) {
        link.href = url.trim();
        link.style.display = 'inline-flex';
        visibleSocialCount++;
      } else {
        link.style.display = 'none';
      }
    });
  });

  document.querySelectorAll('.topbar-socials, .footer-socials').forEach(group => {
    group.style.display = visibleSocialCount > 0 ? 'flex' : 'none';
  });

  // 4. Brochure links & Storage State
  const hasBrochure = Boolean(institution.brochureUrl && institution.brochureUrl.trim());
  document.querySelectorAll('.btn-download-brochure').forEach(btn => {
    if (hasBrochure) {
      btn.href = institution.brochureUrl;
      btn.style.display = 'inline-flex';
    } else {
      btn.style.display = 'none';
    }
  });

  const modalBrochureCta = document.querySelector('#modal-success .brochure-download-cta');
  const modalSuccessSub = document.querySelector('#modal-success .m-success-sub');
  if (modalBrochureCta) {
    modalBrochureCta.style.display = hasBrochure ? 'block' : 'none';
  }
  if (modalSuccessSub) {
    modalSuccessSub.textContent = hasBrochure
      ? 'Thank you for registering. You can now download the official Admissions & Course Brochure below.'
      : 'Thank you for registering. Our Admissions team will share the syllabus and course brochure directly on your WhatsApp.';
  }

  // 4b. Dynamic Website Images (Synced from /AdminEdit/ Website Images tab)
  const imgs = config.images || {};
  const setImgSrc = (selector, src) => {
    if (!src || !src.trim()) return;
    document.querySelectorAll(selector).forEach(el => {
      el.src = src.trim();
    });
  };
  if (imgs.collegeLogo) {
    setImgSrc('.logo-crest-img, .footer-crest-img', imgs.collegeLogo);
    const favicon = document.querySelector('link[rel="icon"]');
    if (favicon) favicon.href = imgs.collegeLogo;
  }
  if (imgs.heroCampus) setImgSrc('.veg-hero-media img', imgs.heroCampus);
  if (imgs.aboutStudents) setImgSrc('.veg-split-media img', imgs.aboutStudents);
  if (imgs.ctaCampus) setImgSrc('.veg-cta-media img', imgs.ctaCampus);
  if (imgs.bciLogo) setImgSrc('#affiliations img[alt*="Bar Council"]', imgs.bciLogo);
  if (imgs.ssjuLogo) setImgSrc('#affiliations img[alt*="Soban Singh"], #affiliations img[alt*="SSJ"]', imgs.ssjuLogo);
  if (imgs.mobileHeroBg) {
    document.documentElement.style.setProperty('--mobile-hero-bg', `url('${imgs.mobileHeroBg.trim()}')`);
  }

  // 5. Form Dropdowns: Course / Program
  const studentProgSelect = document.getElementById('student-program');
  const modalProgSelect = document.getElementById('m-prog');

  const populateProgSelect = (selectEl) => {
    if (!selectEl) return;
    const curVal = selectEl.value;
    selectEl.innerHTML = '<option value="" disabled selected>-- Select Desired Programme --</option>';

    let options = [];
    if (Array.isArray(formConfig?.programOptions) && formConfig.programOptions.length > 0) {
      options = formConfig.programOptions;
    } else if (Array.isArray(courses) && courses.length > 0) {
      options = courses.map(c => ({
        id: c.id,
        value: c.title,
        label: `${c.title} (${c.degreeBadge || c.duration || 'Degree'})`
      }));
    } else {
      options = [
        { id: 'ba-llb-5yr', value: 'B.A. LL.B (5-Year)', label: 'B.A. LL.B (5-Year Integrated Course - After 10+2)' },
        { id: 'llb-3yr', value: 'LL.B (3-Year)', label: 'LL.B (3-Year Professional Course - After Graduation)' }
      ];
    }

    options.forEach(opt => {
      const optEl = document.createElement('option');
      optEl.value = opt.value || opt.label;
      optEl.textContent = opt.label || opt.value;
      selectEl.appendChild(optEl);
    });

    if (curVal && options.some(o => (o.value || o.label) === curVal)) {
      selectEl.value = curVal;
    }
  };

  populateProgSelect(studentProgSelect);
  populateProgSelect(modalProgSelect);

  // 6. Form Dropdowns: State
  const studentStateSelect = document.getElementById('student-state');
  const modalStateSelect = document.getElementById('m-state');

  const populateStateSelect = (selectEl) => {
    if (!selectEl || !formConfig?.stateOptions) return;
    const curVal = selectEl.value;
    selectEl.innerHTML = '<option value="" disabled selected>Select State</option>';
    formConfig.stateOptions.forEach(st => {
      const optEl = document.createElement('option');
      optEl.value = st;
      optEl.textContent = st;
      selectEl.appendChild(optEl);
    });
    if (curVal) selectEl.value = curVal;
  };

  populateStateSelect(studentStateSelect);
  populateStateSelect(modalStateSelect);

  // 7. Form Title & Subtitle & Submit Text
  const applyTitle = document.querySelector('.enquiry-card-title');
  if (applyTitle && formConfig?.heading) applyTitle.innerText = formConfig.heading;

  const applySubtitle = document.querySelector('.enquiry-card-sub');
  if (applySubtitle && formConfig?.subheading) applySubtitle.innerText = formConfig.subheading;

  const btnSubmitApp = document.querySelector('.btn-submit-app span');
  if (btnSubmitApp && formConfig?.submitBtnText) btnSubmitApp.innerText = formConfig.submitBtnText;

  const btnModalSubmit = document.querySelector('.btn-modal-submit span');
  if (btnModalSubmit && formConfig?.submitBtnText) btnModalSubmit.innerText = formConfig.submitBtnText;

  // Field Requirements Sync
  if (formConfig?.fields) {
    const setReq = (id, isReq) => {
      const el = document.getElementById(id);
      if (el) el.required = !!isReq;
    };
    setReq('student-name', formConfig.fields.nameRequired !== false);
    setReq('m-name', formConfig.fields.nameRequired !== false);
    setReq('student-phone', formConfig.fields.mobileRequired !== false);
    setReq('m-phone', formConfig.fields.mobileRequired !== false);
    setReq('student-program', formConfig.fields.programRequired !== false);
    setReq('m-prog', formConfig.fields.programRequired !== false);
    setReq('student-qualification', formConfig.fields.qualificationRequired !== false);
    setReq('m-qual', formConfig.fields.qualificationRequired !== false);
    setReq('student-state', formConfig.fields.stateRequired !== false);
    setReq('m-state', formConfig.fields.stateRequired !== false);
    setReq('student-city', formConfig.fields.cityRequired !== false);
    setReq('m-city', formConfig.fields.cityRequired !== false);
  }

  // 8. Dynamic Programmes Grid (Clean veghld.in-inspired cards)
  const progGrid = document.querySelector('.veg-programs-grid');
  if (progGrid && Array.isArray(courses) && courses.length > 0) {
    const dynCourseImgs = {
      'ba-llb-5yr': imgs.courseBaLlb || COURSE_IMAGE_MAP['ba-llb-5yr'],
      'ba-llb': imgs.courseBaLlb || COURSE_IMAGE_MAP['ba-llb'],
      'llb-3yr': imgs.courseLlb || COURSE_IMAGE_MAP['llb-3yr'],
      'llb': imgs.courseLlb || COURSE_IMAGE_MAP['llb'],
      'llm-2yr': imgs.courseLlm || COURSE_IMAGE_MAP['llm-2yr'],
      'llm': imgs.courseLlm || COURSE_IMAGE_MAP['llm']
    };
    const dynFallbacks = [
      imgs.courseBaLlb || '/images/hero-campus.jpg',
      imgs.courseLlb || '/images/law-library.jpg',
      imgs.courseLlm || '/images/moot-court.jpg'
    ];

    progGrid.classList.remove('cols-1', 'cols-2', 'cols-3');
    if (courses.length === 1) progGrid.classList.add('cols-1');
    else if (courses.length === 2) progGrid.classList.add('cols-2');
    else progGrid.classList.add('cols-3');

    progGrid.innerHTML = courses.map((c, idx) => {
      const imgUrl = dynCourseImgs[c.id] || dynFallbacks[idx % 3];
      const accent = COURSE_ACCENT_MAP[idx % COURSE_ACCENT_MAP.length];
      return `
        <article class="veg-prog-card ${c.isFeatured ? 'is-featured' : ''}">
          <div class="veg-prog-media">
            <img src="${imgUrl}" alt="${c.title}" loading="lazy" />
            <span class="veg-prog-pill">${c.degreeBadge || 'LAW DEGREE'}</span>
          </div>
          <div class="veg-prog-icon-badge accent-${accent}" aria-hidden="true">${c.icon || '⚖️'}</div>
          <div class="veg-prog-body">
            <div class="veg-prog-elig">${c.eligibilityCode || ''}</div>
            <h3 class="veg-prog-title">${c.title}</h3>
            <p class="veg-prog-desc">${c.description || c.subtitle || ''}</p>
            <div class="veg-prog-meta">
              <span><strong>Duration:</strong> ${c.duration}</span>
              <span><strong>Affiliation:</strong> ${c.affiliation}</span>
              <span><strong>Approval:</strong> ${c.approval}</span>
              ${c.annualSeats ? `<span><strong>Annual Intake:</strong> ${c.annualSeats}</span>` : ''}
            </div>
            ${Array.isArray(c.curriculumTags) && c.curriculumTags.length > 0 ? `
              <div class="veg-prog-tags">
                ${c.curriculumTags.slice(0, 4).map(t => `<span>${t}</span>`).join('')}
              </div>
            ` : ''}
          </div>
          <div class="veg-prog-footer">
            <button type="button" class="btn-navy-sm open-modal-btn" data-program="${c.code || c.title}">
              Apply for ${c.code || c.title}
            </button>
            <a href="https://wa.me/${waNum}?text=Hello,%20I%20want%20details%20for%20${encodeURIComponent(c.title)}%20Admissions." target="_blank" rel="noopener" class="veg-prog-wa-link">
              WhatsApp Query →
            </a>
          </div>
        </article>
      `;
    }).join('');
  }

  // 9. Dynamic Stats Programme Count
  const statProgCount = document.getElementById('stat-program-count');
  if (statProgCount && Array.isArray(courses) && courses.length > 0) {
    statProgCount.textContent = String(courses.length);
  }

  // 10. Dynamic Header Navbar 'Programmes' Dropdown
  const progDropdown = document.querySelector('a.nav-item[href="#programs"] + .nav-dropdown-menu');
  if (progDropdown && Array.isArray(courses) && courses.length > 0) {
    progDropdown.innerHTML = `
      ${courses.map(c => `
        <a href="#programs" class="dropdown-link">
          <strong>${c.title}</strong>
          <span class="dd-desc">${c.heroDesc || c.subtitle || c.duration}</span>
        </a>
      `).join('')}
      <a href="#what-you-learn" class="dropdown-link">Curriculum &amp; Clinical Education</a>
    `;
  }

  // 11. Dynamic Footer 'Programmes' List
  const footerProgList = document.getElementById('footer-programs-list');
  if (footerProgList && Array.isArray(courses) && courses.length > 0) {
    footerProgList.innerHTML = `
      ${courses.map(c => `
        <li><a href="#programs">${c.code || c.title} (${c.degreeBadge || c.duration})</a></li>
      `).join('')}
      <li><a href="#what-you-learn">Moot Court &amp; Trial Advocacy</a></li>
      <li><a href="#what-you-learn">Legal Aid &amp; Clinical Education</a></li>
    `;
  }

  // 12. Rebind all modal trigger buttons
  bindModalButtons();
}

// Listen to storage sync events
window.addEventListener('storage', (e) => {
  if (e.key === 'slc_site_config_v1') {
    applySiteConfig();
  }
});

window.addEventListener('slc_site_config_updated', () => {
  applySiteConfig();
});

// Apply configuration immediately from cached storage
applySiteConfig();

// Asynchronously hydrate latest configuration from server
SiteConfigService.initConfig().then(() => {
  applySiteConfig();
}).catch((err) => {
  console.warn('[main.js] Server config hydration note:', err);
});
