(() => {
  function initMiranteAdmin() {
    const form = document.getElementById('mirante-form');
    const previewRoot = document.getElementById('mirante_preview_root');
    if (!form || !previewRoot) {
      return;
    }

    const tokenCountEl = document.getElementById('mirante_inspector_tokens');
    const savingsPillEl = document.getElementById('mirante_inspector_savings');
    const llmsStatusBadgeEl = document.getElementById('mirante_llms_status_badge');
    const masterToggle = form.querySelector('.mirante-master-toggle');
    const statusLabel = document.getElementById('mirante_status_label');
    const signalPreview = document.getElementById('mirante_signal_preview');
    const mdCode = document.getElementById('mirante_preview_md_code');
    const postSelect = document.getElementById('mirante_preview_post_select');
    const mdOpenLink = document.getElementById('mirante_preview_md_open');
    const llmsSelect = document.getElementById('mirante_preview_llms_select');
    const llmsOpenLink = document.getElementById('mirante_preview_llms_open');
    const llmsCode = document.getElementById('mirante_preview_llms_code');
    const runSelfTestBtn = document.getElementById('mirante_run_selftest');
    const selfTestResults = document.getElementById('mirante_selftest_results');
    const healthNavBadge = document.getElementById('mirante_nav_health_badge');
    const dirtyIndicators = document.querySelectorAll('[data-dirty-indicator]');

    const isChecked = (id) => Boolean(document.getElementById(id)?.checked);
    const setChecked = (key, value) => {
      const cb = form.querySelector(`input[type="checkbox"][name$="[${key}]"]`);
      if (cb) {
        cb.checked = Boolean(value);
      }
    };
    const signalValue = (key, fallback = 'no') => {
      const el = document.getElementById(`mirante_${key}`);
      return el ? (el.checked ? 'yes' : 'no') : fallback;
    };
    const setSignalValue = (key, value) => {
      const el = document.getElementById(`mirante_${key}`);
      if (el) {
        el.checked = value === 'yes';
      }
    };

    // Top-level navigation tabs
    const navTabs = Array.from(document.querySelectorAll('.mirante-nav__tab'));
    const navPanels = Array.from(document.querySelectorAll('[data-nav-panel]'));
    const NAV_STORAGE_KEY = 'mirante_active_nav';

    function activateNav(target, persist = true) {
      if (!target || !navPanels.some((p) => p.getAttribute('data-nav-panel') === target)) {
        return;
      }
      navTabs.forEach((tab) => {
        tab.setAttribute('aria-selected', tab.getAttribute('data-nav') === target ? 'true' : 'false');
      });
      navPanels.forEach((panel) => {
        panel.hidden = panel.getAttribute('data-nav-panel') !== target;
      });
      if (persist) {
        try {
          window.sessionStorage.setItem(NAV_STORAGE_KEY, target);
        } catch (_) {}
      }
    }

    navTabs.forEach((tab, index) => {
      tab.addEventListener('click', () => {
        activateNav(tab.getAttribute('data-nav'));
      });
      tab.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') {
          return;
        }
        event.preventDefault();
        const nextIndex = event.key === 'ArrowRight'
          ? (index + 1) % navTabs.length
          : (index - 1 + navTabs.length) % navTabs.length;
        const nextTab = navTabs[nextIndex];
        nextTab?.focus();
        activateNav(nextTab?.getAttribute('data-nav'));
      });
    });

    const rawHash = window.location.hash.replace(/^#/, '');
    const hashTab = rawHash === 'settings' ? 'markdown' : rawHash;
    let savedTab = '';
    try {
      savedTab = window.sessionStorage.getItem(NAV_STORAGE_KEY) || '';
      if (savedTab === 'settings') savedTab = 'markdown';
    } catch (_) {}
    if (hashTab && navPanels.some((p) => p.getAttribute('data-nav-panel') === hashTab)) {
      activateNav(hashTab, false);
    } else if (savedTab && navPanels.some((p) => p.getAttribute('data-nav-panel') === savedTab)) {
      activateNav(savedTab, false);
    }

    function buildLlmsPreview() {
      const isFullPreview = llmsSelect?.value === 'full';
      if (isFullPreview) {
        if (!isChecked('mirante_enabled') || !isChecked('mirante_llms_full_enabled')) {
          return '# /llms-full.txt is currently disabled.';
        }
        return previewRoot.dataset.llmsFull || '';
      }
      if (!isChecked('mirante_enabled') || !isChecked('mirante_llms_txt_enabled')) {
        return '# /llms.txt is currently disabled.';
      }
      const siteName = previewRoot.dataset.siteName || 'WordPress Site';
      const siteDesc = previewRoot.dataset.siteDesc || '';
      const customIntro = (document.getElementById('mirante_llms_intro')?.value || '').trim();
      const intro = customIntro || siteDesc;
      const homeUrl = (previewRoot.dataset.homeUrl || 'https://example.com/').replace(/\/+$/, '');
      const sitemapUrl = (previewRoot.dataset.sitemapUrl || '').trim();
      const entries = previewRoot.dataset.llmsEntries || '';

      const lines = [`# ${siteName}`, ''];
      if (intro) {
        lines.push(`> ${intro.replace(/\s+/g, ' ')}`, '');
      }
      lines.push('## Content', '', entries);

      let taxMap = {};
      try {
        taxMap = JSON.parse(previewRoot.dataset.llmsTaxonomies || '{}') || {};
      } catch (_) {
        taxMap = {};
      }
      form.querySelectorAll('input[type="checkbox"][name$="[llms_taxonomies][]"]:checked').forEach((cb) => {
        const group = taxMap[cb.value];
        if (group && Array.isArray(group.lines) && group.lines.length > 0) {
          lines.push('', `## ${group.label || cb.value}`, '', ...group.lines);
        }
      });

      const extraMarkdown = (document.getElementById('mirante_llms_extra_markdown')?.value || '').trim();
      if (extraMarkdown) {
        lines.push('', extraMarkdown);
      }

      lines.push('', '## Optional', '', `- [Site Homepage](${homeUrl}/)`);
      if (isChecked('mirante_llms_full_enabled')) {
        lines.push(`- [Full Content Archive](${homeUrl}/llms-full.txt)`);
      }
      if (sitemapUrl) {
        lines.push(`- [XML Sitemap](${sitemapUrl})`);
      }

      return lines.join('\n');
    }

    function syncDependentState() {
      const enabled = isChecked('mirante_enabled');
      const mdEnabled = isChecked('mirante_markdown_enabled');
      const llmsEnabled = isChecked('mirante_llms_txt_enabled');
      const signalsEnabled = isChecked('mirante_content_signal_enabled');

      document.querySelector('[data-dependent-group="enabled"]')?.classList.toggle('is-disabled', !enabled);
      document.querySelector('[data-dependent-group="markdown"]')?.classList.toggle('is-disabled', !mdEnabled);
      document.querySelectorAll('[data-dependent-group="llms"]').forEach((el) => {
        el.classList.toggle('is-disabled', !llmsEnabled);
      });
      document.querySelector('[data-dependent-group="signals"]')?.classList.toggle('is-disabled', !signalsEnabled);

      if (masterToggle && statusLabel) {
        masterToggle.classList.toggle('is-paused', !enabled);
        statusLabel.textContent = enabled
          ? (masterToggle.dataset.labelActive || 'Active')
          : (masterToggle.dataset.labelPaused || 'Paused');
      }

      if (signalPreview) {
        if (!signalsEnabled) {
          signalPreview.textContent = signalPreview.dataset.disabledLabel || 'Content-Signal header disabled';
        } else {
          const aiTrain = signalValue('signal_ai_train', 'no');
          const search = signalValue('signal_search', 'yes');
          const aiInput = signalValue('signal_ai_input', 'yes');
          signalPreview.textContent = `Content-Signal: ai-train=${aiTrain}, search=${search}, ai-input=${aiInput}`;
        }
      }
    }

    function updateMetrics(approxTokens) {
      const enabled = isChecked('mirante_enabled');
      const offLabel = previewRoot.dataset.labelOff || 'Off';
      const okLabel = previewRoot.dataset.labelOk || '200 OK';
      const savings = Number(previewRoot.dataset.mdSavings || 0);
      const mdActive = enabled && isChecked('mirante_markdown_enabled');

      if (tokenCountEl) {
        tokenCountEl.textContent = mdActive ? `${approxTokens} tokens` : offLabel;
      }
      if (savingsPillEl) {
        if (mdActive && savings >= 5) {
          savingsPillEl.textContent = `-${savings}%`;
          savingsPillEl.hidden = false;
        } else {
          savingsPillEl.hidden = true;
        }
      }
      const isFullPreview = llmsSelect?.value === 'full';
      const llmsActive = enabled && (isFullPreview ? isChecked('mirante_llms_full_enabled') : isChecked('mirante_llms_txt_enabled'));
      if (llmsStatusBadgeEl) {
        llmsStatusBadgeEl.textContent = llmsActive ? okLabel : offLabel;
      }
      if (llmsOpenLink) {
        const homeUrl = (previewRoot.dataset.homeUrl || '').replace(/\/+$/, '');
        llmsOpenLink.href = `${homeUrl}/${isFullPreview ? 'llms-full.txt' : 'llms.txt'}`;
      }
    }

    function updatePreview() {
      const enabled = isChecked('mirante_enabled');
      const mdEnabled = enabled && isChecked('mirante_markdown_enabled');
      const withFm = isChecked('mirante_include_frontmatter');

      let approx = 0;
      if (mdCode) {
        if (!mdEnabled) {
          mdCode.textContent = '# Markdown endpoints are currently disabled.';
        } else {
          const text = (withFm ? previewRoot.dataset.mdFull : previewRoot.dataset.mdNofm) || '';
          mdCode.textContent = text;
          approx = Math.max(1, Math.ceil(text.length / 4));
        }
      }

      if (llmsCode) {
        llmsCode.textContent = buildLlmsPreview();
      }

      syncDependentState();
      updateMetrics(approx);
    }

    function statusTagLabel(status) {
      if (status === 'pass') return previewRoot.dataset.statusPass || 'OK';
      if (status === 'fail') return previewRoot.dataset.statusFail || 'Fail';
      return previewRoot.dataset.statusWarn || 'Warn';
    }

    function renderSelfTest(data) {
      if (!selfTestResults) {
        return;
      }
      selfTestResults.textContent = '';

      const score = Number(data.score || 0);
      const passed = Number(data.passed || 0);
      const total = Number(data.total || 0);
      const verdict = score >= 80
        ? (previewRoot.dataset.msgReady || 'Ready for AI agents')
        : (previewRoot.dataset.msgNeedsAttention || 'Needs attention');

      if (healthNavBadge) {
        healthNavBadge.textContent = `${passed}/${total}`;
        healthNavBadge.hidden = false;
      }

      const summary = document.createElement('div');
      summary.className = 'mirante-health-summary';
      const verdictEl = document.createElement('span');
      verdictEl.textContent = verdict;
      const scoreEl = document.createElement('span');
      scoreEl.textContent = `${score}% (${passed}/${total})`;
      summary.append(verdictEl, scoreEl);
      selfTestResults.appendChild(summary);

      const list = document.createElement('ul');
      list.className = 'mirante-health-list';

      (data.checks || []).forEach((check) => {
        const status = check.status || 'warn';
        const row = document.createElement('li');
        row.className = 'mirante-health-row';

        const top = document.createElement('div');
        top.className = 'mirante-health-row__top';
        const title = document.createElement('span');
        title.className = 'mirante-health-row__title';
        title.textContent = check.label || check.id;
        const tag = document.createElement('span');
        tag.className = `mirante-status-tag mirante-status-tag--${status}`;
        tag.textContent = statusTagLabel(status);
        top.append(title, tag);
        row.appendChild(top);

        if (check.detail) {
          const detail = document.createElement('p');
          detail.className = 'mirante-health-row__detail';
          detail.textContent = check.detail;
          row.appendChild(detail);
        }

        if (check.fix) {
          const fix = document.createElement('p');
          fix.className = 'mirante-health-row__fix';
          fix.textContent = check.fix;
          row.appendChild(fix);
        }

        list.appendChild(row);
      });

      selfTestResults.appendChild(list);
    }

    async function runSelfTest() {
      if (!selfTestResults) {
        return;
      }
      const triggerBtns = document.querySelectorAll('#mirante_run_selftest, [data-run-selftest]');
      triggerBtns.forEach((btn) => {
        btn.disabled = true;
      });

      selfTestResults.textContent = '';
      const loadingBox = document.createElement('div');
      loadingBox.className = 'mirante-health-empty';
      const loadingText = document.createElement('p');
      loadingText.textContent = previewRoot.dataset.msgRunning || 'Running loopback checks...';
      loadingBox.appendChild(loadingText);
      selfTestResults.appendChild(loadingBox);

      try {
        const body = new URLSearchParams({
          action: previewRoot.dataset.ajaxAction || 'mirante_selftest',
          nonce: previewRoot.dataset.ajaxNonce || '',
        });
        const res = await fetch(previewRoot.dataset.ajaxUrl || '', {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin',
        });
        const json = await res.json();
        if (!res.ok || !json?.success) {
          throw new Error(json?.data?.message || `HTTP ${res.status}`);
        }
        renderSelfTest(json.data);
      } catch (err) {
        selfTestResults.textContent = '';
        const errWrap = document.createElement('div');
        errWrap.className = 'mirante-health-empty';
        const errMsg = document.createElement('p');
        errMsg.textContent = err instanceof Error ? err.message : 'Self-test failed.';
        errWrap.appendChild(errMsg);
        selfTestResults.appendChild(errWrap);
      } finally {
        triggerBtns.forEach((btn) => {
          btn.disabled = false;
        });
      }
    }

    runSelfTestBtn?.addEventListener('click', runSelfTest);
    selfTestResults?.addEventListener('click', (event) => {
      const target = event.target;
      if (target instanceof Element && target.closest('[data-run-selftest]')) {
        runSelfTest();
      }
    });

    const transferWrap = form.querySelector('[data-transfer]');
    if (transferWrap) {
      const exportBtn = transferWrap.querySelector('[data-export-json]');
      const importBtn = transferWrap.querySelector('[data-import-json]');
      const fileInput = transferWrap.querySelector('[data-import-file]');
      const statusEl = transferWrap.querySelector('[data-transfer-status]');

      const showStatus = (msg, isError = false) => {
        if (!statusEl) return;
        statusEl.textContent = msg;
        statusEl.classList.toggle('is-error', isError);
        statusEl.hidden = false;
      };

      const boolKeys = [
        'enabled',
        'markdown_enabled',
        'negotiation_enabled',
        'suffix_enabled',
        'include_frontmatter',
        'strip_hidden',
        'include_comments',
        'respect_noindex',
        'llms_txt_enabled',
        'llms_full_enabled',
        'content_signal_enabled',
        'discovery_headers',
      ];

      exportBtn?.addEventListener('click', () => {
        const settings = {};
        boolKeys.forEach((k) => {
          const cb = form.querySelector(`input[type="checkbox"][name$="[${k}]"]`);
          if (cb) settings[k] = cb.checked;
        });
        settings.llms_intro = document.getElementById('mirante_llms_intro')?.value || '';
        settings.llms_max_items = Number(document.getElementById('mirante_llms_max_items')?.value || 50);
        settings.cache_ttl = Number(document.getElementById('mirante_cache_ttl')?.value || 3600);
        settings.signal_ai_train = signalValue('signal_ai_train', 'no');
        settings.signal_search = signalValue('signal_search', 'yes');
        settings.signal_ai_input = signalValue('signal_ai_input', 'yes');
        settings.post_types = Array.from(
          form.querySelectorAll('input[type="checkbox"][name$="[post_types][]"]:checked')
        ).map((el) => el.value);
        settings.llms_taxonomies = Array.from(
          form.querySelectorAll('input[type="checkbox"][name$="[llms_taxonomies][]"]:checked')
        ).map((el) => el.value);
        settings.llms_extra_markdown = document.getElementById('mirante_llms_extra_markdown')?.value || '';

        const payload = {
          plugin: 'mirante',
          version: transferWrap.getAttribute('data-version') || '1.1.4',
          settings,
        };
        const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'mirante-settings.json';
        document.body.appendChild(a);
        a.click();
        a.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
        showStatus(transferWrap.getAttribute('data-msg-exported') || 'Settings exported to JSON.');
      });

      importBtn?.addEventListener('click', () => fileInput?.click());

      fileInput?.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        if (!file) return;
        const invalidMsg = transferWrap.getAttribute('data-msg-invalid') || 'Invalid Mirante JSON file.';

        try {
          const parsed = JSON.parse(await file.text());
          if (parsed && typeof parsed === 'object' && typeof parsed.plugin === 'string' && parsed.plugin !== 'mirante') {
            showStatus(invalidMsg, true);
            return;
          }
          const candidate = parsed?.settings && typeof parsed.settings === 'object' ? parsed.settings : parsed;
          if (!candidate || typeof candidate !== 'object' || Array.isArray(candidate)) {
            showStatus(invalidMsg, true);
            return;
          }
          boolKeys.forEach((k) => {
            if (typeof candidate[k] === 'boolean') {
              setChecked(k, candidate[k]);
            }
          });
          if (typeof candidate.llms_intro === 'string' && document.getElementById('mirante_llms_intro')) {
            document.getElementById('mirante_llms_intro').value = candidate.llms_intro.slice(0, 500);
          }
          if (typeof candidate.llms_max_items === 'number' && document.getElementById('mirante_llms_max_items')) {
            document.getElementById('mirante_llms_max_items').value = String(Math.max(5, Math.min(200, Math.round(candidate.llms_max_items))));
          }
          if (typeof candidate.cache_ttl === 'number' && document.getElementById('mirante_cache_ttl')) {
            document.getElementById('mirante_cache_ttl').value = String(Math.max(0, Math.min(86400, Math.round(candidate.cache_ttl))));
          }
          ['signal_ai_train', 'signal_search', 'signal_ai_input'].forEach((k) => {
            if (candidate[k] === 'yes' || candidate[k] === 'no') {
              setSignalValue(k, candidate[k]);
            }
          });
          if (Array.isArray(candidate.post_types) && candidate.post_types.length > 0) {
            const selected = new Set(candidate.post_types.map((v) => String(v)));
            form.querySelectorAll('input[type="checkbox"][name$="[post_types][]"]').forEach((cb) => {
              cb.checked = selected.has(cb.value);
            });
          }
          if (Array.isArray(candidate.llms_taxonomies)) {
            const selectedTax = new Set(candidate.llms_taxonomies.map((v) => String(v)));
            form.querySelectorAll('input[type="checkbox"][name$="[llms_taxonomies][]"]').forEach((cb) => {
              cb.checked = selectedTax.has(cb.value);
            });
          }
          if (typeof candidate.llms_extra_markdown === 'string' && document.getElementById('mirante_llms_extra_markdown')) {
            document.getElementById('mirante_llms_extra_markdown').value = candidate.llms_extra_markdown.slice(0, 4000);
          }
          updatePreview();
          dirtyIndicators.forEach((el) => {
            el.hidden = false;
          });
          showStatus(transferWrap.getAttribute('data-msg-imported') || 'Settings loaded into preview. Click "Save changes" to apply.');
        } catch (_) {
          showStatus(invalidMsg, true);
        } finally {
          fileInput.value = '';
        }
      });
    }

    const resetBtn = document.querySelector('[data-confirm-reset]');
    resetBtn?.addEventListener('click', (event) => {
      const message = resetBtn.getAttribute('data-confirm-reset') || 'Restore defaults?';
      if (!window.confirm(message)) {
        event.preventDefault();
      }
    });

    const markDirty = () => {
      dirtyIndicators.forEach((el) => {
        el.hidden = false;
      });
    };

    form.addEventListener('input', (event) => {
      if (event.target instanceof Element && event.target.closest('#mirante_preview_root [id^="mirante_preview_"]')) {
        return;
      }
      markDirty();
      updatePreview();
    });
    form.addEventListener('change', (event) => {
      if (
        event.target instanceof Element
        && (event.target.id === 'mirante_preview_post_select'
          || event.target.id === 'mirante_preview_llms_select')
      ) {
        return;
      }
      markDirty();
      updatePreview();
    });
    form.addEventListener('submit', () => {
      dirtyIndicators.forEach((el) => {
        el.hidden = true;
      });
    });
    llmsSelect?.addEventListener('change', updatePreview);

    postSelect?.addEventListener('change', async () => {
      const postId = postSelect.value;
      const action = previewRoot.dataset.previewAction;
      const nonce = previewRoot.dataset.previewNonce;
      const ajaxUrl = previewRoot.dataset.ajaxUrl;
      if (!postId || !action || !nonce || !ajaxUrl) {
        return;
      }

      postSelect.disabled = true;
      if (mdCode) {
        mdCode.textContent = '...';
      }

      try {
        const body = new URLSearchParams({
          action,
          nonce,
          post_id: postId,
        });
        const res = await fetch(ajaxUrl, {
          method: 'POST',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
          body: body.toString(),
          credentials: 'same-origin',
        });
        const json = await res.json();
        if (!res.ok || !json?.success || !json.data) {
          throw new Error(json?.data?.message || `HTTP ${res.status}`);
        }
        const d = json.data;
        previewRoot.dataset.mdFull = d.full || '';
        previewRoot.dataset.mdNofm = d.no_frontmatter || '';
        previewRoot.dataset.mdSavings = String(d.savings || 0);
        if (mdOpenLink && d.url) {
          mdOpenLink.href = d.url;
        }
        updatePreview();
      } catch (err) {
        if (mdCode) {
          mdCode.textContent = err instanceof Error ? `# ${err.message}` : '# Failed to load preview.';
        }
      } finally {
        postSelect.disabled = false;
      }
    });

    document.querySelectorAll('[data-copy-target]').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const targetId = btn.getAttribute('data-copy-target');
        const source = targetId ? document.getElementById(targetId) : null;
        if (!source) {
          return;
        }
        const text = source.textContent || '';
        const defaultLabel = previewRoot.dataset.labelCopy || 'Copy';
        const copiedLabel = previewRoot.dataset.labelCopied || 'Copied';
        let copied = false;
        if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
          try {
            await navigator.clipboard.writeText(text);
            copied = true;
          } catch (_) {
            copied = false;
          }
        }
        if (!copied) {
          const ta = document.createElement('textarea');
          ta.value = text;
          ta.setAttribute('readonly', '');
          ta.style.position = 'fixed';
          ta.style.top = '-9999px';
          ta.style.opacity = '0';
          document.body.appendChild(ta);
          ta.focus();
          ta.select();
          try {
            copied = document.execCommand('copy');
          } catch (_) {
            copied = false;
          }
          ta.remove();
        }
        if (copied) {
          btn.textContent = copiedLabel;
          btn.classList.add('is-copied');
          window.setTimeout(() => {
            btn.textContent = defaultLabel;
            btn.classList.remove('is-copied');
          }, 1600);
        }
      });
    });

    updatePreview();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initMiranteAdmin, { once: true });
  } else {
    initMiranteAdmin();
  }
})();
