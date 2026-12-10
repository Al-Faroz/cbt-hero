(() => {
    'use strict';
    const app = document.getElementById('psychResultApp');
    if (!app) return;
    const $ = id => document.getElementById(id);
    const base = app.dataset.api;
    const jadwalApi = app.dataset.jadwalApi;
    const scoringApi = app.dataset.scoringApi;
    let schedule = null;
    let hasVersionMismatch = false;
    let hasIntegrityMismatch = false;
    const canViewResponses = app.dataset.canViewResponses === '1';
    const canScore = app.dataset.canScore === '1';
    const canExport = app.dataset.canExport === '1';
    const canFinalize = app.dataset.canFinalize === '1';
    const canAudit = app.dataset.canAudit === '1';

    const feedback = (message, error = false) => {
        $('psychResultFeedback').textContent = message || '';
        $('psychResultFeedback').className = 'cbt-inline-feedback mt-2' + (message ? (error ? ' is-error' : ' is-info') : '');
    };
    const api = async (url, method = 'GET', payload = null, extraHeaders = {}) => {
        const headers = {Accept: 'application/json', ...extraHeaders};
        if (method !== 'GET') headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        if (payload !== null) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, {
            method, credentials: 'same-origin', headers,
            ...(payload === null ? {} : {body: JSON.stringify(payload)}),
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || result?.ok !== true) throw new Error(result?.error?.message || 'Permintaan gagal.');
        return result.data;
    };
    const cell = value => {
        const td = document.createElement('td'); td.textContent = value == null || value === '' ? '-' : String(value); return td;
    };
    const htmlToText = value => {
        const parsed = new DOMParser().parseFromString(String(value || ''), 'text/html');
        return (parsed.body.textContent || '').replace(/\s+/g, ' ').trim();
    };
    const loadSchedules = async () => {
        const options = await api(jadwalApi + '/options');
        const rows = options.psychology_schedules || [];
        $('psychResultSchedule').replaceChildren(new Option('Pilih Jadwal Psikologis', ''),
            ...rows.map(item => new Option(item.kegiatan_nama + ' · ' + item.psych_instrument_name + ' · ' + item.psych_version_label
                + ' · ' + item.mulai_at, item.id)));
    };
    const renderSummary = summary => {
        const root = $('psychResultSummary'); root.replaceChildren();
        if (!summary) { root.textContent = 'Ringkasan belum tersedia.'; return; }
        const counts = document.createElement('div');
        counts.className = 'mb-2 fw-semibold';
        counts.textContent = 'Hasil: ' + summary.result_count + ' · Scoring lengkap: ' + summary.complete_count
            + ' · Menunggu: ' + summary.pending_count;
        root.append(counts);
        const format = stats => stats && stats.count
            ? 'n=' + stats.count + ' · mean ' + stats.mean + ' · median ' + stats.median
                + ' · min ' + stats.min + ' · max ' + stats.max + ' · SD ' + stats.standard_deviation
            : 'Belum ada skor lengkap.';
        const raw = document.createElement('div');
        raw.textContent = 'Total skor mentah: ' + format(summary.raw_score);
        root.append(raw);
        const normalized = document.createElement('div');
        normalized.textContent = 'Total skor normalisasi (0–100): ' + format(summary.normalized_score);
        root.append(normalized);
        const normalizationStates = Object.entries(summary.normalization_status || {})
            .map(([status, count]) => status + ': ' + count).join(' · ');
        const normalizationNote = document.createElement('div');
        normalizationNote.className = 'small text-secondary';
        normalizationNote.textContent = 'Status normalisasi: ' + (normalizationStates || 'belum ada hasil scoring lengkap');
        root.append(normalizationNote);
        for (const dimension of summary.dimensions || []) {
            const line = document.createElement('div');
            line.textContent = dimension.code + ' · ' + dimension.name + ' · mentah: ' + format(dimension.raw_score || dimension.statistics)
                + ' · normalisasi: ' + format(dimension.normalized_score);
            root.append(line);
        }
        const integrityIssues = [
            ['Versi instrumen', summary.version_mismatch_count],
            ['Relasi Jadwal', summary.schedule_link_mismatch_count],
            ['Status Attempt', summary.attempt_status_mismatch_count],
            ['Membership peserta', summary.membership_mismatch_count],
            ['Relasi pointer–Attempt–snapshot', summary.pointer_relation_mismatch_count],
            ['Status finalisasi snapshot–Jadwal', summary.finalization_mismatch_count],
            ['Pointer Attempt pengganti', summary.attempt_replacement_mismatch_count],
            ['Pointer versi snapshot', summary.snapshot_version_mismatch_count],
            ['Attempt terbaru tanpa official pointer', summary.missing_official_pointer_count],
        ].filter(([, count]) => Number(count || 0) > 0);
        if (integrityIssues.length) {
            const warning = document.createElement('div');
            warning.className = 'text-danger fw-semibold mt-2';
            warning.textContent = 'PERINGATAN INTEGRITAS DATA: ' + integrityIssues
                .map(([label, count]) => label + ' ' + count).join(' · ')
                + '. Hasil terkait tidak masuk statistik; export/PDF dan finalisasi diblokir sampai data diperiksa.';
            root.append(warning);
        }
        const note = document.createElement('div');
        note.className = 'text-secondary mt-2';
        note.textContent = summary.note || 'Statistik deskriptif, bukan interpretasi klinis.';
        root.append(note);
    };
    const loadResults = async () => {
        const id = Number($('psychResultSchedule').value || 0);
        if (!id) return;
        const data = await api(base + '/jadwal/' + id + '/results');
        schedule = data.schedule;
        hasVersionMismatch = Number(data.summary?.version_mismatch_count || 0) > 0;
        hasIntegrityMismatch = [
            'version_mismatch_count', 'schedule_link_mismatch_count', 'attempt_status_mismatch_count',
            'membership_mismatch_count', 'pointer_relation_mismatch_count', 'finalization_mismatch_count',
            'attempt_replacement_mismatch_count', 'snapshot_version_mismatch_count',
            'missing_official_pointer_count',
        ].some(key => Number(data.summary?.[key] || 0) > 0);
        renderSummary(data.summary);
        if (canFinalize && $('psychFinalizeResults')) $('psychFinalizeResults').disabled = Boolean(schedule.results_finalized_at) || hasIntegrityMismatch;
        if (canExport && $('psychExportResults')) $('psychExportResults').disabled = hasIntegrityMismatch;
        if (canExport && $('psychExportXlsx')) $('psychExportXlsx').disabled = hasIntegrityMismatch;
        if (canExport && $('psychPrintResults')) $('psychPrintResults').disabled = hasIntegrityMismatch;
        if (canFinalize && $('psychFinalizeResults')) $('psychFinalizeResults').textContent = schedule.results_finalized_at ? 'Hasil FINAL'
            : (hasVersionMismatch ? 'Versi Instrumen Bermasalah' : (hasIntegrityMismatch ? 'Integritas Data Bermasalah' : 'Finalisasi Hasil'));
        const body = $('psychResultRows'); body.replaceChildren();
        for (const item of data.items || []) {
            const tr = document.createElement('tr');
            tr.append(cell(item.nomor_peserta_snapshot + ' · ' + item.nama_snapshot));
            tr.append(cell(item.final_score));
            tr.append(cell(!item.version_consistent ? 'VERSI TIDAK COCOK' : (item.report_status || item.scoring_status)));
            const action = document.createElement('td');
            if (canViewResponses) {
                const button = document.createElement('button');
                button.type = 'button'; button.className = 'btn btn-sm btn-outline-primary';
                button.textContent = 'Detail';
                button.disabled = item.version_consistent === false || item.membership_consistent === false
                    || item.pointer_relation_consistent === false || item.schedule_link_consistent === false
                    || item.attempt_status_consistent === false || item.finalization_consistent === false
                    || item.attempt_pointer_latest === false || item.snapshot_pointer_latest === false;
                if (!button.disabled) button.addEventListener('click', () => loadDetail(item.result_snapshot_id));
                action.append(button);
            } else action.textContent = 'Detail terbatas';
            tr.append(action); body.append(tr);
        }
        if (!data.items?.length) {
            const tr = document.createElement('tr');
            const message = data.items_restricted
                ? 'Daftar skor individual dibatasi. Ringkasan agregat tetap tersedia di atas.'
                : 'Belum ada hasil yang tersedia.';
            const td = cell(message); td.colSpan = 4; tr.append(td); body.append(tr);
        }
        if (canScore) await loadPending();
        if (canAudit) await loadAuditHistory();
        feedback(data.items_restricted
            ? 'Ringkasan tersedia · daftar skor individual dibatasi · ' + (schedule.instrument_name || 'Instrumen Psikologi')
            : (data.items || []).length + ' hasil tersedia · ' + (schedule.instrument_name || 'Instrumen Psikologi'));
    };
    const loadPending = async () => {
        const id = Number($('psychResultSchedule').value || 0);
        if (!canScore || !$('psychPendingRows')) return;
        const data = await api(base + '/jadwal/' + id + '/pending-scoring');
        const root = $('psychPendingRows'); root.replaceChildren();
        if (!data.items?.length) {
            root.textContent = 'Tidak ada koreksi tertunda.';
            return;
        }
        for (const item of data.items) {
            const meta = item.metadata_json ? JSON.parse(item.metadata_json) : {};
            const card = document.createElement('div'); card.className = 'border rounded p-3';
            const title = document.createElement('div'); title.className = 'fw-semibold';
            title.textContent = item.nomor_peserta_snapshot + ' · ' + item.nama_snapshot + ' · Item ' + item.sequence_no;
            const question = document.createElement('div'); question.className = 'mt-2';
            question.textContent = htmlToText(item.content_html);
            const answer = document.createElement('div'); answer.className = 'small text-secondary mt-2';
            const value = item.answer?.text ?? item.answer?.selected ?? '';
            answer.textContent = 'Jawaban: ' + (Array.isArray(value) ? value.join(', ') : String(value || '(kosong)'));
            const form = document.createElement('form'); form.className = 'mt-2';
            const score = document.createElement('input'); score.type = 'number'; score.min = '0'; score.max = String(item.max_point);
            score.step = '0.01'; score.required = true; score.className = 'form-control form-control-sm mb-2';
            score.placeholder = 'Nilai 0–' + item.max_point;
            const reason = document.createElement('input'); reason.type = 'text'; reason.required = true;
            reason.maxLength = 500; reason.className = 'form-control form-control-sm mb-2';
            reason.placeholder = 'Alasan penilaian';
            const submit = document.createElement('button'); submit.type = 'submit';
            submit.className = 'btn btn-sm btn-cbt-primary'; submit.textContent = 'Simpan Nilai';
            form.append(score, reason, submit);
            form.addEventListener('submit', async event => {
                event.preventDefault(); submit.disabled = true;
                try {
                    await api(scoringApi + '/' + item.response_id + '/manual-score', 'POST', {
                        score: Number(score.value), reason: reason.value.trim(),
                    });
                    await loadResults();
                    feedback('Nilai manual tersimpan.');
                } catch (error) { feedback(error.message, true); submit.disabled = false; }
            });
            card.append(title, question, answer, form); root.append(card);
        }
    };
    const loadAuditHistory = async () => {
        const root = $('psychAuditHistory');
        const id = Number($('psychResultSchedule').value || 0);
        if (!canAudit || !root || !id) return;
        const data = await api(base + '/jadwal/' + id + '/audit-history');
        root.replaceChildren();
        if (!data.items?.length) {
            root.textContent = 'Belum ada catatan audit untuk Jadwal ini.';
            return;
        }
        const list = document.createElement('ol');
        list.className = 'list-group list-group-flush';
        for (const item of data.items) {
            const row = document.createElement('li');
            row.className = 'list-group-item px-0';
            const heading = document.createElement('div');
            heading.className = 'fw-semibold';
            heading.textContent = item.action + ' · ' + item.actor_realm + ' #' + (item.actor_id ?? '-');
            const detail = document.createElement('div');
            detail.className = 'text-secondary';
            detail.textContent = (item.created_at || '') + ' · ' + (item.description || item.entity_type + ' #' + item.entity_id);
            row.append(heading, detail);
            if (item.action === 'MANUAL_SCORE' && item.after_json) {
                try {
                    const before = item.before_json ? JSON.parse(item.before_json) : {};
                    const after = JSON.parse(item.after_json);
                    const change = document.createElement('div');
                    change.className = 'small text-secondary';
                    const oldScore = before.manual_score ?? before.effective_score ?? '—';
                    const newScore = after.manual_score ?? after.effective_score ?? '—';
                    change.textContent = 'Nilai: ' + oldScore + ' → ' + newScore
                        + (after.reason ? ' · Alasan: ' + after.reason : '');
                    row.append(change);
                } catch (_) {
                    // Keep the audit entry visible even if legacy JSON is malformed.
                }
            }
            list.append(row);
        }
        root.append(list);
        if (data.items.length >= Number(data.limit || 200)) {
            const note = document.createElement('div');
            note.className = 'text-secondary mt-2';
            note.textContent = 'Menampilkan maksimal ' + data.limit + ' catatan terbaru.';
            root.append(note);
        }
    };
    const loadDetail = async snapshotId => {
        if (!canViewResponses || !$('psychResultDetail')) return;
        try {
            const data = await api(base + '/results/' + snapshotId);
            const root = $('psychResultDetail'); root.replaceChildren();
            const heading = document.createElement('div'); heading.className = 'fw-semibold mb-2';
            heading.textContent = data.result.nama_snapshot + ' · ' + data.result.nomor_peserta_snapshot;
            root.append(heading);
            if (canExport && canViewResponses) {
                const printLink = document.createElement('a');
                printLink.className = 'btn btn-sm btn-outline-secondary mb-3';
                printLink.href = base + '/results/' + snapshotId + '/print';
                printLink.target = '_blank';
                printLink.rel = 'noopener';
                printLink.textContent = 'PDF Individual';
                root.append(printLink);
            }
            const score = document.createElement('div'); score.className = 'fs-5 fw-semibold mb-3';
            const scoringComplete = data.result.scoring_status === 'COMPLETE';
            const normalizationStatus = data.payload?.normalization_status || 'NOT_CONFIGURED';
            const normalizedValue = scoringComplete ? data.payload?.total_normalized_score : null;
            score.textContent = 'Skor mentah: ' + (scoringComplete ? (data.result.final_score ?? '—') : 'Belum lengkap')
                + ' · normalisasi: ' + (normalizedValue == null ? '—' : normalizedValue + '/100')
                + ' · status: ' + normalizationStatus;
            root.append(score);
            const population = document.createElement('div'); population.className = 'small text-secondary mb-2';
            population.textContent = 'Kunci populasi: ' + (data.payload?.population_key_snapshot || 'tidak tersedia');
            root.append(population);
            if (scoringComplete && data.payload?.total_norm) {
                const totalNorm = document.createElement('div'); totalNorm.className = 'mb-3';
                const totalTitle = document.createElement('div'); totalTitle.className = 'fw-semibold';
                totalTitle.textContent = 'Norma Total: ' + data.payload.total_norm.category;
                totalNorm.append(totalTitle);
                if (data.payload.total_norm.interpretation) {
                    const interpretation = document.createElement('div');
                    interpretation.textContent = data.payload.total_norm.interpretation;
                    totalNorm.append(interpretation);
                }
                root.append(totalNorm);
            }
            const dimensions = document.createElement('div'); dimensions.className = 'mb-3';
            const dimTitle = document.createElement('div'); dimTitle.className = 'fw-semibold'; dimTitle.textContent = 'Dimensi';
            dimensions.append(dimTitle);
            for (const dimension of data.dimensions || []) {
                const line = document.createElement('div');
                line.textContent = dimension.code + ' · ' + dimension.name + ': '
                    + (scoringComplete ? (dimension.raw_score ?? '—') : '—')
                    + ' · normalisasi: ' + (scoringComplete ? (dimension.normalized_score ?? '—') : '—')
                    + (scoringComplete && dimension.category ? ' · ' + dimension.category : '');
                dimensions.append(line);
                if (scoringComplete && dimension.interpretation) {
                    const interpretation = document.createElement('div');
                    interpretation.className = 'small text-secondary mb-2';
                    interpretation.textContent = dimension.interpretation;
                    dimensions.append(interpretation);
                }
            }
            root.append(dimensions);
            const normalizedDimensions = data.result.scoring_status === 'COMPLETE'
                ? (data.dimensions || []).filter(dimension =>
                dimension.normalized_score != null && Number.isFinite(Number(dimension.normalized_score))
                && Number(dimension.normalized_score) >= 0 && Number(dimension.normalized_score) <= 100
            ) : [];
            const profile = document.createElement('div');
            profile.className = 'mb-3';
            const profileTitle = document.createElement('div');
            profileTitle.className = 'fw-semibold';
            profileTitle.textContent = 'Profil Dimensi (Skor Normalisasi 0–100)';
            profile.append(profileTitle);
            if (normalizedDimensions.length) {
                for (const dimension of normalizedDimensions) {
                    const row = document.createElement('div');
                    row.className = 'd-flex align-items-center gap-2 small mt-2';
                    const label = document.createElement('span');
                    label.className = 'text-truncate';
                    label.style.width = '34%';
                    label.textContent = dimension.code + ' · ' + dimension.name;
                    const track = document.createElement('div');
                    track.className = 'flex-grow-1 rounded bg-body-secondary overflow-hidden';
                    track.style.height = '10px';
                    const bar = document.createElement('div');
                    bar.className = 'h-100 rounded';
                    bar.style.width = Number(dimension.normalized_score) + '%';
                    bar.style.background = '#527a67';
                    const value = document.createElement('span');
                    value.className = 'text-end';
                    value.style.width = '42px';
                    value.textContent = String(dimension.normalized_score);
                    track.append(bar);
                    row.append(label, track, value);
                    profile.append(row);
                }
            } else {
                const unavailable = document.createElement('div');
                unavailable.className = 'small text-secondary';
                unavailable.textContent = 'Profil ternormalisasi belum tersedia. Skor mentah tidak dibandingkan lintas dimensi karena skala maksimum dapat berbeda.';
                profile.append(unavailable);
            }
            root.append(profile);
            const note = document.createElement('div'); note.className = 'small text-secondary mb-3';
            note.textContent = 'Norma: ' + (data.payload?.norm_status || 'belum diterapkan')
                + ' · kebijakan ' + (data.payload?.norm_policy || 'tidak tersedia')
                + ' · normalisasi: ' + (data.payload?.normalization_status || 'NOT_CONFIGURED')
                + '. Skor mentah bukan diagnosis atau interpretasi klinis.';
            root.append(note);
            const list = document.createElement('ol'); list.className = 'small ps-3';
            for (const item of data.items || []) {
                const li = document.createElement('li');
                const itemPending = ['PENDING', 'PENDING_MANUAL', 'NEEDS_REVIEW'].includes(item.scoring_state);
                const itemScore = scoringComplete && !itemPending ? (item.raw_score ?? '—') : '—';
                li.textContent = item.question_type + ' · skor '
                    + (itemPending ? 'menunggu penilaian' : itemScore);
                list.append(li);
            }
            root.append(list);
        } catch (error) { feedback(error.message, true); }
    };
    if (canExport && $('psychExportResults')) $('psychExportResults').addEventListener('click', async () => {
        const id = Number($('psychResultSchedule').value || 0);
        if (!id || hasIntegrityMismatch) return;
        $('psychExportResults').disabled = true;
        try {
            const response = await fetch(base + '/jadwal/' + id + '/export', {
                method: 'GET', credentials: 'same-origin', headers: {Accept: 'text/csv'},
            });
            if (!response.ok) {
                const result = await response.json().catch(() => null);
                throw new Error(result?.error?.message || 'Export CSV gagal.');
            }
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url; link.download = 'hasil-psikologi-jadwal-' + id + '.csv';
            document.body.append(link); link.click(); link.remove();
            URL.revokeObjectURL(url);
            feedback('Export CSV berhasil dibuat.');
        } catch (error) {
            feedback(error.message, true);
        } finally {
            if ($('psychExportResults')) $('psychExportResults').disabled = hasIntegrityMismatch;
        }
    });
    if (canExport && $('psychPrintResults')) $('psychPrintResults').addEventListener('click', () => {
        const id = Number($('psychResultSchedule').value || 0);
        if (!id || hasIntegrityMismatch) return;
        window.open(base + '/jadwal/' + id + '/print', '_blank', 'noopener');
    });
    if (canExport && $('psychExportXlsx')) $('psychExportXlsx').addEventListener('click', async () => {
        const id = Number($('psychResultSchedule').value || 0);
        if (!id) return;
        $('psychExportXlsx').disabled = true;
        try {
            const response = await fetch(base + '/jadwal/' + id + '/export/xlsx', {
                method: 'GET', credentials: 'same-origin',
                headers: {Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'},
            });
            if (!response.ok) {
                const result = await response.json().catch(() => null);
                throw new Error(result?.error?.message || 'Export Excel gagal.');
            }
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url; link.download = 'hasil-psikologi-jadwal-' + id + '.xlsx';
            document.body.append(link); link.click(); link.remove();
            URL.revokeObjectURL(url);
            feedback('Export Excel berhasil dibuat.');
        } catch (error) {
            feedback(error.message, true);
        } finally {
            if ($('psychExportXlsx')) $('psychExportXlsx').disabled = hasIntegrityMismatch;
        }
    });
    if (canFinalize && $('psychFinalizeResults')) $('psychFinalizeResults').addEventListener('click', async () => {
        const id = Number($('psychResultSchedule').value || 0);
        if (!id || !schedule || schedule.results_finalized_at || hasIntegrityMismatch) return;
        if (!window.confirm('Finalisasi hasil Psikologi? Setelah FINAL, koreksi dan perubahan hasil tidak dapat dilakukan.')) return;
        const key = 'psych-result-finalize:' + (window.crypto?.randomUUID?.() || (Date.now() + '-' + Math.random().toString(36).slice(2)));
        $('psychFinalizeResults').disabled = true;
        try {
            await api(base.replace('/psychology', '/results') + '/jadwal/' + id + '/finalize',
                'POST', {}, {'Idempotency-Key': key});
            await loadResults();
            feedback('Hasil Psikologi berhasil difinalisasi.');
        } catch (error) {
            feedback(error.message, true);
            if ($('psychFinalizeResults')) $('psychFinalizeResults').disabled = false;
        }
    });
    $('psychResultSchedule').addEventListener('change', () => loadResults().catch(error => feedback(error.message, true)));
    loadSchedules().catch(error => feedback(error.message, true));
})();
