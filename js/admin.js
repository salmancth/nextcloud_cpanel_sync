/**
 * cPanel Mail Sync – Admin Panel
 * Nextcloud App: cpanelmail
 */

(function () {
    'use strict';

    const APP_ID = 'cpanelmail';
    const BASE   = OC.generateUrl('/apps/' + APP_ID);

    // -------------------------------------------------------------------------
    // Utility helpers
    // -------------------------------------------------------------------------

    function csrfHeaders() {
        return {
            'Content-Type': 'application/json',
            'requesttoken': OC.requestToken,
        };
    }

    async function apiGet(path) {
        const res = await fetch(BASE + path, { headers: { 'requesttoken': OC.requestToken } });
        return res.json();
    }

    async function apiPost(path, body) {
        const res = await fetch(BASE + path, {
            method: 'POST',
            headers: csrfHeaders(),
            body: JSON.stringify(body),
        });
        return res.json();
    }

    async function apiDelete(path) {
        const res = await fetch(BASE + path, {
            method: 'DELETE',
            headers: { 'requesttoken': OC.requestToken },
        });
        return res.json();
    }

    async function apiPut(path, body) {
        const res = await fetch(BASE + path, {
            method: 'PUT',
            headers: csrfHeaders(),
            body: JSON.stringify(body),
        });
        return res.json();
    }

    function showToast(msg, type = 'success') {
        OCP.Toast && OCP.Toast[type] ? OCP.Toast[type](msg) : alert(msg);
    }

    function formatBytes(mb) {
        if (!mb || mb === 0) return 'unlimited';
        if (mb >= 1024) return (mb / 1024).toFixed(1) + ' GB';
        return mb + ' MB';
    }

    function escHtml(str) {
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    // -------------------------------------------------------------------------
    // Settings Tab
    // -------------------------------------------------------------------------

    async function loadSettings() {
        const data = await apiGet('/admin/settings');

        document.getElementById('cm-hostname').value      = data.hostname      || '';
        document.getElementById('cm-port').value          = data.port          || '2083';
        document.getElementById('cm-username').value      = data.username      || '';
        document.getElementById('cm-domain').value        = data.domain        || '';
        document.getElementById('cm-default-quota').value = data.default_quota || '500';
        document.getElementById('cm-email-prefix').value  = data.email_prefix  || '';
        document.getElementById('cm-auto-create').checked = data.auto_create   === '1';
        document.getElementById('cm-auto-delete').checked = data.auto_delete   === '1';

        const tokenInfo = document.getElementById('cm-token-info');
        if (data.api_token_set) {
            tokenInfo.textContent = '✓ API token is configured (leave blank to keep current)';
            tokenInfo.className   = 'cm-token-set';
        } else {
            tokenInfo.textContent = '⚠ No API token configured';
            tokenInfo.className   = 'cm-token-missing';
        }
    }

    async function saveSettings(e) {
        e.preventDefault();
        const btn = document.getElementById('cm-save-btn');
        btn.disabled    = true;
        btn.textContent = 'Saving…';

        const payload = {
            hostname:      document.getElementById('cm-hostname').value.trim(),
            port:          document.getElementById('cm-port').value.trim(),
            username:      document.getElementById('cm-username').value.trim(),
            api_token:     document.getElementById('cm-api-token').value.trim(),
            domain:        document.getElementById('cm-domain').value.trim(),
            default_quota: document.getElementById('cm-default-quota').value.trim(),
            email_prefix:  document.getElementById('cm-email-prefix').value.trim(),
            auto_create:   document.getElementById('cm-auto-create').checked ? '1' : '0',
            auto_delete:   document.getElementById('cm-auto-delete').checked ? '1' : '0',
        };

        const res = await apiPost('/admin/settings', payload);
        btn.disabled    = false;
        btn.textContent = 'Save Settings';

        if (res.success) {
            showToast(res.message || 'Settings saved.', 'success');
            document.getElementById('cm-api-token').value = '';
            loadSettings();
        } else {
            showToast(res.error || 'Failed to save.', 'error');
        }
    }

    async function testConnection() {
        const btn = document.getElementById('cm-test-btn');
        btn.disabled    = true;
        btn.textContent = 'Testing…';

        const res = await apiPost('/admin/test-connection', {});
        btn.disabled    = false;
        btn.textContent = 'Test Connection';

        const el = document.getElementById('cm-test-result');
        el.style.display = 'block';
        if (res.success) {
            el.className  = 'cm-test-ok';
            el.textContent = '✓ ' + res.message;
        } else {
            el.className  = 'cm-test-fail';
            el.textContent = '✗ ' + res.message;
        }
    }

    // -------------------------------------------------------------------------
    // Sync Tab
    // -------------------------------------------------------------------------

    async function syncEmails() {
        const btn = document.getElementById('cm-sync-btn');
        btn.disabled    = true;
        btn.textContent = '⟳ Syncing…';

        const table = document.getElementById('cm-email-table');
        table.innerHTML = '<tr><td colspan="6" class="cm-loading-row"><span class="icon-loading-small"></span> Loading email accounts…</td></tr>';

        const res = await apiGet('/admin/sync');
        btn.disabled    = false;
        btn.textContent = '⟳ Refresh';

        if (!res.success) {
            table.innerHTML = `<tr><td colspan="6" class="cm-error-row">Error: ${escHtml(res.error)}</td></tr>`;
            return;
        }

        document.getElementById('cm-sync-count').textContent = res.total + ' account(s) found';

        if (!res.cpanel_accounts.length) {
            table.innerHTML = '<tr><td colspan="6" class="cm-empty-row">No email accounts found on this domain.</td></tr>';
            return;
        }

        table.innerHTML = res.cpanel_accounts.map(acc => {
            const quotaBar  = acc.quota_mb > 0
                ? `<div class="cm-quota-bar"><div class="cm-quota-fill" style="width:${Math.min(100, (acc.used_mb / acc.quota_mb) * 100)}%"></div></div>${formatBytes(acc.used_mb)} / ${formatBytes(acc.quota_mb)}`
                : '(unlimited)';

            const ncBadge = acc.nc_user
                ? `<span class="cm-badge cm-badge-linked" title="Linked to NC user: ${escHtml(acc.nc_user)}">✓ ${escHtml(acc.nc_user)}</span>`
                : `<span class="cm-badge cm-badge-unlinked">Not linked</span>`;

            return `
            <tr>
                <td><strong>${escHtml(acc.email)}</strong></td>
                <td>${ncBadge}</td>
                <td>${quotaBar}</td>
                <td>${acc.suspended ? '<span class="cm-badge cm-badge-warn">Suspended</span>' : '<span class="cm-badge cm-badge-ok">Active</span>'}</td>
                <td>
                    <button class="btn btn-sm cm-btn-pass" data-email="${escHtml(acc.email)}" title="Change Password">🔑 Password</button>
                    <button class="btn btn-sm cm-btn-del" data-email="${escHtml(acc.email)}" title="Delete Email">🗑 Delete</button>
                </td>
            </tr>`;
        }).join('');

        // Orphaned mappings
        if (res.orphaned_mappings && res.orphaned_mappings.length) {
            const orphanSection = document.getElementById('cm-orphaned-section');
            orphanSection.style.display = 'block';
            document.getElementById('cm-orphaned-list').innerHTML = res.orphaned_mappings.map(m =>
                `<li>${escHtml(m.nc_user_id)} → <code>${escHtml(m.email)}</code> <em>(missing from cPanel)</em></li>`
            ).join('');
        }

        // Attach event listeners
        table.querySelectorAll('.cm-btn-del').forEach(btn => {
            btn.addEventListener('click', () => deleteEmail(btn.dataset.email));
        });
        table.querySelectorAll('.cm-btn-pass').forEach(btn => {
            btn.addEventListener('click', () => showPasswordModal(btn.dataset.email));
        });
    }

    async function deleteEmail(email) {
        if (!confirm(`Delete email account: ${email}\n\nThis action CANNOT be undone!`)) return;

        const res = await apiDelete('/admin/email/' + encodeURIComponent(email));
        if (res.success) {
            showToast(res.message, 'success');
            syncEmails();
        } else {
            showToast(res.error || 'Delete failed.', 'error');
        }
    }

    function showPasswordModal(email) {
        const modal = document.getElementById('cm-password-modal');
        modal.querySelector('.cm-modal-email').textContent = email;
        modal.dataset.email = email;
        document.getElementById('cm-new-password').value = '';
        document.getElementById('cm-password-result').style.display = 'none';
        modal.style.display = 'flex';
    }

    async function submitPasswordChange() {
        const modal = document.getElementById('cm-password-modal');
        const email = modal.dataset.email;
        const pass  = document.getElementById('cm-new-password').value.trim();

        const res = await apiPut('/admin/email/' + encodeURIComponent(email) + '/password', { password: pass });
        const resultEl = document.getElementById('cm-password-result');
        resultEl.style.display = 'block';

        if (res.success) {
            let msg = res.message;
            if (res.generated_password && !pass) {
                msg += `<br>Generated password: <code>${escHtml(res.generated_password)}</code>`;
            }
            resultEl.innerHTML = '✓ ' + msg;
            resultEl.className = 'cm-test-ok';
        } else {
            resultEl.innerHTML = '✗ ' + escHtml(res.error);
            resultEl.className = 'cm-test-fail';
        }
    }

    // -------------------------------------------------------------------------
    // Create Email Tab
    // -------------------------------------------------------------------------

    async function createEmail(e) {
        e.preventDefault();
        const btn = document.getElementById('cm-create-btn');
        btn.disabled    = true;
        btn.textContent = 'Creating…';

        const payload = {
            username: document.getElementById('cm-new-username').value.trim(),
            password: document.getElementById('cm-new-email-pass').value.trim(),
            quota:    document.getElementById('cm-new-quota').value.trim() || 0,
            nc_user:  document.getElementById('cm-new-nc-user').value.trim(),
        };

        const res = await apiPost('/admin/email', payload);
        btn.disabled    = false;
        btn.textContent = 'Create Email Account';

        const resultEl = document.getElementById('cm-create-result');
        resultEl.style.display = 'block';

        if (res.success) {
            let html = `✓ ${escHtml(res.message)}`;
            if (res.generated_password && !payload.password) {
                html += `<br>⚠ Save this password – it will not be shown again:<br><code>${escHtml(res.generated_password)}</code>`;
            }
            resultEl.innerHTML = html;
            resultEl.className = 'cm-result-ok';
            document.getElementById('cm-create-form').reset();
        } else {
            resultEl.innerHTML = '✗ ' + escHtml(res.error);
            resultEl.className = 'cm-result-fail';
        }
    }

    // -------------------------------------------------------------------------
    // Tab switching
    // -------------------------------------------------------------------------

    function initTabs() {
        const tabs    = document.querySelectorAll('.cm-tab-btn');
        const panels  = document.querySelectorAll('.cm-tab-panel');

        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t   => t.classList.remove('cm-tab-active'));
                panels.forEach(p => p.style.display = 'none');
                tab.classList.add('cm-tab-active');
                document.getElementById('cm-panel-' + tab.dataset.tab).style.display = 'block';
            });
        });

        // Show first tab
        tabs[0].click();
    }

    // -------------------------------------------------------------------------
    // DOM Bootstrap
    // -------------------------------------------------------------------------

    function buildUI() {
        const root = document.getElementById('cpanelmail-admin-root');
        root.innerHTML = `
<div class="cm-wrapper">
    <div class="cm-header">
        <span class="cm-logo">📧</span>
        <div>
            <h2>cPanel Mail Sync</h2>
            <p>Synchronize Nextcloud users with cPanel email accounts</p>
        </div>
    </div>

    <!-- Tabs -->
    <div class="cm-tabs">
        <button class="cm-tab-btn" data-tab="settings">⚙ Settings</button>
        <button class="cm-tab-btn" data-tab="sync">⟳ Sync &amp; Manage</button>
        <button class="cm-tab-btn" data-tab="create">＋ Create Email</button>
    </div>

    <!-- ===================== SETTINGS PANEL ===================== -->
    <div id="cm-panel-settings" class="cm-tab-panel">
        <form id="cm-settings-form">
            <h3>cPanel Connection</h3>
            <div class="cm-form-grid">
                <div class="cm-field">
                    <label>Hostname / IP</label>
                    <input id="cm-hostname" type="text" placeholder="yourdomain.com or server IP" />
                    <small>Your cPanel server hostname (not the panel URL)</small>
                </div>
                <div class="cm-field">
                    <label>cPanel Port</label>
                    <input id="cm-port" type="number" placeholder="2083" value="2083" />
                    <small>Default: 2083 (SSL) or 2082 (non-SSL)</small>
                </div>
                <div class="cm-field">
                    <label>cPanel Username</label>
                    <input id="cm-username" type="text" placeholder="cpanel_account_user" />
                </div>
                <div class="cm-field">
                    <label>API Token</label>
                    <input id="cm-api-token" type="password" placeholder="Leave blank to keep existing token" />
                    <small id="cm-token-info"></small>
                    <small>Generate in cPanel → Manage API Tokens</small>
                </div>
                <div class="cm-field">
                    <label>Email Domain</label>
                    <input id="cm-domain" type="text" placeholder="yourdomain.com" />
                    <small>The domain to create email accounts under</small>
                </div>
                <div class="cm-field">
                    <label>Email Username Prefix (optional)</label>
                    <input id="cm-email-prefix" type="text" placeholder="e.g. nc_ → nc_john@domain.com" />
                </div>
                <div class="cm-field">
                    <label>Default Mailbox Quota (MB)</label>
                    <input id="cm-default-quota" type="number" placeholder="500" value="500" />
                    <small>0 = unlimited</small>
                </div>
            </div>

            <h3>Automation</h3>
            <div class="cm-toggle-row">
                <label class="cm-toggle">
                    <input id="cm-auto-create" type="checkbox" checked />
                    <span class="cm-toggle-slider"></span>
                </label>
                <div>
                    <strong>Auto-create email on user creation</strong>
                    <p>When an admin creates a new Nextcloud user, automatically create a cPanel email account.</p>
                </div>
            </div>
            <div class="cm-toggle-row">
                <label class="cm-toggle">
                    <input id="cm-auto-delete" type="checkbox" />
                    <span class="cm-toggle-slider"></span>
                </label>
                <div>
                    <strong>Auto-delete email on user deletion</strong>
                    <p>When disabled (recommended), you will be prompted before any email is deleted. When enabled, emails are silently removed when the NC user is deleted.</p>
                </div>
            </div>

            <div class="cm-action-row">
                <button type="submit" id="cm-save-btn" class="btn btn-primary">Save Settings</button>
                <button type="button" id="cm-test-btn" class="btn">Test Connection</button>
            </div>
            <div id="cm-test-result" style="display:none" class="cm-test-result"></div>
        </form>
    </div>

    <!-- ===================== SYNC PANEL ===================== -->
    <div id="cm-panel-sync" class="cm-tab-panel" style="display:none">
        <div class="cm-sync-header">
            <div>
                <h3>Email Accounts on cPanel</h3>
                <span id="cm-sync-count" class="cm-count-badge"></span>
            </div>
            <button id="cm-sync-btn" class="btn btn-primary">⟳ Refresh</button>
        </div>

        <div id="cm-orphaned-section" style="display:none" class="cm-orphaned-box">
            <strong>⚠ Orphaned Mappings</strong> – these NC users have a stored mapping but no email exists in cPanel:
            <ul id="cm-orphaned-list"></ul>
        </div>

        <div class="cm-table-wrap">
            <table class="cm-table">
                <thead>
                    <tr>
                        <th>Email Address</th>
                        <th>Nextcloud User</th>
                        <th>Storage</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="cm-email-table">
                    <tr><td colspan="6" class="cm-empty-row">Click Refresh to load email accounts.</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===================== CREATE PANEL ===================== -->
    <div id="cm-panel-create" class="cm-tab-panel" style="display:none">
        <h3>Create Email Account Manually</h3>
        <form id="cm-create-form">
            <div class="cm-form-grid">
                <div class="cm-field">
                    <label>Email Username <span class="required">*</span></label>
                    <input id="cm-new-username" type="text" placeholder="john.doe" required />
                    <small>Username part before the @. Domain from settings will be appended.</small>
                </div>
                <div class="cm-field">
                    <label>Password</label>
                    <input id="cm-new-email-pass" type="password" placeholder="Leave blank to auto-generate" />
                </div>
                <div class="cm-field">
                    <label>Quota (MB)</label>
                    <input id="cm-new-quota" type="number" placeholder="Default from settings" min="0" />
                </div>
                <div class="cm-field">
                    <label>Link to Nextcloud User (optional)</label>
                    <input id="cm-new-nc-user" type="text" placeholder="Nextcloud username" />
                    <small>Creates a mapping for sync tracking</small>
                </div>
            </div>
            <div class="cm-action-row">
                <button type="submit" id="cm-create-btn" class="btn btn-primary">Create Email Account</button>
            </div>
            <div id="cm-create-result" style="display:none" class="cm-create-result"></div>
        </form>
    </div>
</div>

<!-- Password Change Modal -->
<div id="cm-password-modal" class="cm-modal-overlay" style="display:none">
    <div class="cm-modal">
        <h3>Change Email Password</h3>
        <p>Account: <strong class="cm-modal-email"></strong></p>
        <div class="cm-field">
            <label>New Password</label>
            <input id="cm-new-password" type="password" placeholder="Leave blank to auto-generate" />
        </div>
        <div id="cm-password-result" style="display:none" class="cm-test-result"></div>
        <div class="cm-modal-actions">
            <button class="btn btn-primary" id="cm-modal-save">Update Password</button>
            <button class="btn" id="cm-modal-close">Cancel</button>
        </div>
    </div>
</div>`;
    }

    function bindEvents() {
        document.getElementById('cm-settings-form').addEventListener('submit', saveSettings);
        document.getElementById('cm-test-btn').addEventListener('click', testConnection);
        document.getElementById('cm-sync-btn').addEventListener('click', syncEmails);
        document.getElementById('cm-create-form').addEventListener('submit', createEmail);
        document.getElementById('cm-modal-save').addEventListener('click', submitPasswordChange);
        document.getElementById('cm-modal-close').addEventListener('click', () => {
            document.getElementById('cm-password-modal').style.display = 'none';
        });
        // Close modal on backdrop click
        document.getElementById('cm-password-modal').addEventListener('click', function (e) {
            if (e.target === this) this.style.display = 'none';
        });
    }

    // -------------------------------------------------------------------------
    // Nextcloud User Delete Hook
    // Intercepts the NC user deletion flow to prompt about email deletion
    // -------------------------------------------------------------------------

    function hookUserDeletion() {
        // Nextcloud fires a custom event / we override the user list delete action
        // This uses MutationObserver to catch the delete dialog when it appears
        const observer = new MutationObserver(() => {
            const deleteBtn = document.querySelector('#rightContent .userActionsMenu .delete');
            if (deleteBtn && !deleteBtn.dataset.cmHooked) {
                deleteBtn.dataset.cmHooked = 'true';
                deleteBtn.addEventListener('click', async (e) => {
                    // Get username from the currently selected user row
                    const userRow = document.querySelector('#rightContent .selectedUserItem');
                    const userId  = userRow ? userRow.dataset.id : null;
                    if (!userId) return;

                    // Check if there's a mapped email
                    const mapRes = await apiGet('/admin/mappings');
                    if (!mapRes.success) return;

                    const mapping = (mapRes.data || []).find(m => m.nc_user_id === userId);
                    if (!mapping) return;

                    // Show our prompt
                    const shouldDelete = confirm(
                        `The Nextcloud user "${userId}" has a linked email account:\n${mapping.email}\n\nDo you also want to DELETE this email from cPanel?\n\nClick OK to delete the email, Cancel to keep it.`
                    );

                    if (shouldDelete) {
                        const delRes = await apiDelete('/admin/email/' + encodeURIComponent(mapping.email));
                        if (delRes.success) {
                            showToast(`Email ${mapping.email} deleted from cPanel.`, 'success');
                        } else {
                            showToast('Warning: Could not delete cPanel email: ' + (delRes.error || 'Unknown error'), 'error');
                        }
                    }
                }, true); // capture phase so we run before NC's own handler
            }
        });

        observer.observe(document.body, { childList: true, subtree: true });
    }

    // -------------------------------------------------------------------------
    // Init
    // -------------------------------------------------------------------------

    function init() {
        const root = document.getElementById('cpanelmail-admin-root');
        if (!root) return;

        buildUI();
        bindEvents();
        initTabs();
        loadSettings();
        hookUserDeletion();
    }

    // Nextcloud injects settings panels dynamically — DOMContentLoaded may
    // have already fired by the time this script runs.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();
