(() => {
    'use strict';
    const app = document.getElementById('psychInstrumentApp');
    if (!app) return;
    const $ = id => document.getElementById(id);
    const base = app.dataset.api;
    const state = {kegiatan: [], instruments: [], instrument: null, version: null, detail: null};

    const feedback = (message, error = false) => {
        $('psychFeedback').textContent = message || '';
        $('psychFeedback').className = 'cbt-inline-feedback mt-2' + (message ? (error ? ' is-error' : ' is-info') : '');
    };
    const api = async (url, method = 'GET', payload = null) => {
        const headers = {Accept: 'application/json'};
        if (method !== 'GET') headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        if (payload !== null) headers['Content-Type'] = 'application/json';
        const response = await fetch(url, {
            method, credentials: 'same-origin', headers,
            ...(payload === null ? {} : {body: JSON.stringify(payload)}),
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || result?.ok !== true) {
            throw new Error(result?.error?.message || 'Permintaan instrumen gagal.');
        }
        return result.data;
    };
    const parseJson = id => {
        try {
            const value = JSON.parse($(id).value || '[]');
            if (!Array.isArray(value)) throw new Error('Format harus JSON array.');
            return value;
        } catch (error) {
            throw new Error($(id).id + ': ' + error.message);
        }
    };
    const currentKegiatanId = () => Number($('psychKegiatan').value || 0);
    const requireVersion = () => {
        if (!state.instrument || !state.version) throw new Error('Pilih Instrumen dan Versi terlebih dahulu.');
        if (state.version.status !== 'DRAFT') throw new Error('Versi tidak lagi DRAFT. Buat versi baru untuk perubahan.');
        return Number(state.version.id);
    };
    const toggleEditor = () => {
        const enabled = Boolean(state.version && state.version.status === 'DRAFT');
        for (const id of ['psychSectionForm','psychDimensionForm','psychItemForm','psychNormForm'])
            $(id).querySelectorAll('input,select,textarea,button').forEach(node => { node.disabled = !enabled; });
        for (const id of ['psychPreflight','psychPublish','psychNewVersion'])
            $(id).disabled = !state.instrument || (id !== 'psychNewVersion' && !state.version);
        $('psychVersion').disabled = !state.instrument;
    };

    const loadKegiatan = async () => {
        const data = await api(base.replace('/psychology', '/jadwal') + '/options');
        state.kegiatan = data.psychological_kegiatan || [];
        $('psychKegiatan').replaceChildren(new Option('Pilih Kegiatan Psikologis', ''),
            ...state.kegiatan.map(item => new Option(item.nama + ' · ' + item.tahun_pelajaran + ' · ' + item.semester, item.id)));
    };

    const loadInstruments = async () => {
        state.instrument = null; state.version = null; state.detail = null;
        $('psychInstrumentList').replaceChildren();
        $('psychVersion').replaceChildren(new Option('Versi', ''));
        $('psychVersionDetail').textContent = 'Pilih instrumen.';
        $('psychSelectedTitle').textContent = 'Pilih Instrumen';
        $('psychVersionStatus').textContent = 'Belum ada versi dipilih.';
        $('psychPreflightResult').replaceChildren();
        toggleEditor();
        const kegiatanId = currentKegiatanId();
        if (!kegiatanId) return;
        const data = await api(base + '/instruments?kegiatan_id=' + kegiatanId);
        state.instruments = data.items || [];
        if (!state.instruments.length) {
            $('psychInstrumentList').textContent = 'Belum ada instrumen.';
            return;
        }
        for (const instrument of state.instruments) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-outline-secondary text-start';
            const category = ({PERSONALITY:'Kepribadian',INTEREST:'Minat',ATTITUDE:'Sikap',MOTIVATION:'Motivasi',LEARNING_STYLE:'Gaya dan Kebiasaan Belajar'})[instrument.category] || 'Kategori belum diatur';
            button.textContent = instrument.nama + ' · ' + category + ' · ' + (instrument.status || 'DRAFT');
            button.addEventListener('click', () => selectInstrument(instrument.id));
            $('psychInstrumentList').append(button);
        }
    };

    const selectInstrument = async id => {
        state.instrument = state.instruments.find(item => Number(item.id) === Number(id)) || null;
        state.version = null; state.detail = null;
        $('psychSelectedTitle').textContent = state.instrument?.nama || 'Instrumen';
        const versions = state.instrument?.versions || [];
        $('psychVersion').replaceChildren(new Option('Pilih Versi', ''),
            ...versions.map(item => new Option(item.version_label + ' · ' + item.status, item.id)));
        $('psychVersion').disabled = false;
        if (versions.length) {
            $('psychVersion').value = String(versions[0].id);
            await selectVersion(versions[0].id);
        } else {
            $('psychVersionDetail').textContent = 'Instrumen belum memiliki versi.';
            toggleEditor();
        }
    };

    const selectVersion = async id => {
        if (!id) return;
        const detail = await api(base + '/versions/' + id);
        state.detail = detail;
        state.version = {id: detail.id, status: detail.status, version_label: detail.version_label};
        $('psychVersionStatus').textContent = 'Status ' + detail.status + ' · ' + detail.version_label
            + (detail.locked_at ? ' · Terkunci sejak ' + detail.locked_at : '');
        renderDetail();
        toggleEditor();
    };

    const renderDetail = () => {
        const detail = state.detail;
        $('psychVersionDetail').replaceChildren();
        if (!detail) return;
        const dims = detail.dimensions || [];
        $('psychNormDimension').replaceChildren(new Option('Total instrumen', ''),
            ...dims.map(item => new Option(item.code + ' · ' + item.name, item.id)));
        const sections = detail.sections || [];
        $('psychItemSection').replaceChildren(new Option('Pilih Section', ''),
            ...sections.map(item => new Option(item.name + ' · ' + item.section_type, item.id)));
        const wrapper = document.createElement('div');
        for (const section of sections) {
            const card = document.createElement('div');
            card.className = 'border rounded p-3 mb-2';
            const title = document.createElement('div');
            title.className = 'fw-semibold';
            title.textContent = section.sort_order + '. ' + section.name + ' · ' + section.section_type + ' · ' + section.response_mode;
            const sub = document.createElement('div');
            sub.className = 'small text-secondary';
            sub.textContent = (section.items || []).length + ' item';
            const list = document.createElement('ol');
            list.className = 'small mb-0 mt-2';
            for (const item of section.items || []) {
                const li = document.createElement('li');
                li.textContent = item.stable_key + ' · ' + item.item_type + ' · revisi #' + item.psych_item_revision_id
                    + ' · ' + (item.options || []).length + ' opsi'
                    + ((item.dimension_map || []).length ? ' · dimensi ' + item.dimension_map.map(map => map.dimension_code + ' ' + map.weight_percent + '%').join(', ') : '');
                list.append(li);
            }
            card.append(title, sub, list); wrapper.append(card);
        }
        if (!sections.length) wrapper.textContent = 'Belum ada section.';
        const dimensionLine = document.createElement('div');
        dimensionLine.className = 'small text-secondary mt-3';
        dimensionLine.textContent = 'Dimensi (gunakan ID ini pada matriks/alokasi): ' + dims.map(item => '#' + item.id + ' ' + item.code + ' — ' + item.name).join(', ');
        wrapper.append(dimensionLine);
        const norms = detail.norms || [];
        const normLine = document.createElement('div');
        normLine.className = 'small text-secondary mt-1';
        normLine.textContent = 'Norma versi: ' + norms.length + ' baris. Norma tidak diterapkan otomatis tanpa kelompok norma yang cocok.';
        wrapper.append(normLine);
        $('psychVersionDetail').append(wrapper);
    };

    const refreshSelected = async () => {
        if (!state.instrument) return loadInstruments();
        await loadInstruments();
        await selectInstrument(state.instrument.id);
    };

    $('psychKegiatan').addEventListener('change', () => loadInstruments().catch(error => feedback(error.message, true)));
    $('psychVersion').addEventListener('change', () => selectVersion($('psychVersion').value).catch(error => feedback(error.message, true)));

    $('psychCreateForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            if (!currentKegiatanId()) throw new Error('Pilih Kegiatan Psikologis.');
            const data = await api(base + '/kegiatan/' + currentKegiatanId() + '/instruments', 'POST', {
                nama: $('psychName').value.trim(),
                category: $('psychCategory').value,
                scoring_model: $('psychScoringModel').value,
                notes: $('psychNotes').value,
            });
            $('psychName').value = ''; $('psychNotes').value = '';
            await loadInstruments();
            await selectInstrument(data.instrument_id);
            feedback('Instrumen berhasil dibuat. Lengkapi section, dimensi, dan item sebelum publikasi.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychNewVersion').addEventListener('click', async () => {
        try {
            if (!state.instrument) throw new Error('Pilih instrumen.');
            const label = window.prompt('Label versi baru (contoh: v2):');
            if (!label) return;
            const instrumentId = Number(state.instrument.id);
            const data = await api(base + '/instruments/' + instrumentId + '/versions', 'POST', {version_label: label});
            await loadInstruments(); await selectInstrument(instrumentId);
            $('psychVersion').value = String(data.version_id); await selectVersion(data.version_id);
            feedback('Versi baru dibuat sebagai DRAFT. Versi lama tetap tidak berubah.');
        } catch (error) { feedback(error.message, true); }
    });

    const syncItemEditor = () => {
        const section = (state.detail?.sections || []).find(item => Number(item.id) === Number($('psychItemSection').value));
        if (!section) return;
        const written = section.response_mode === 'TEXT';
        $('psychItemType').value = section.response_mode;
        $('psychItemOptions').disabled = written;
        $('psychItemScoreMap').disabled = written;
        if (written) {
            $('psychItemOptions').value = '[]';
            $('psychItemScoreMap').value = '[]';
        } else if (!$('psychItemOptions').value.trim() || $('psychItemOptions').value.trim() === '[]') {
            $('psychItemOptions').value = '[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]';
        }
    };
    $('psychItemSection').addEventListener('change', syncItemEditor);

    $('psychSectionType').addEventListener('change', () => {
        $('psychResponseMode').value = $('psychSectionType').value === 'WRITTEN' ? 'TEXT' : 'SELECT_ONE';
    });
    $('psychSectionForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            await api(base + '/versions/' + versionId + '/sections', 'POST', {
                section_key: $('psychSectionKey').value.trim(), name: $('psychSectionName').value.trim(),
                section_type: $('psychSectionType').value, response_mode: $('psychResponseMode').value,
                sort_order: Number($('psychSectionOrder').value), instructions_html: $('psychSectionInstructions').value,
                is_required: true,
            });
            await selectVersion(versionId); $('psychSectionForm').reset();
            $('psychSectionOrder').value = '1'; $('psychResponseMode').value = 'SELECT_ONE';
            feedback('Section ditambahkan.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychDimensionForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            await api(base + '/versions/' + versionId + '/dimensions', 'POST', {
                code: $('psychDimensionCode').value.trim(), name: $('psychDimensionName').value.trim(),
                description: $('psychDimensionDescription').value, sort_order: Number($('psychDimensionOrder').value),
            });
            await selectVersion(versionId); $('psychDimensionForm').reset(); $('psychDimensionOrder').value = '1';
            feedback('Dimensi ditambahkan.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychUploadMedia').addEventListener('click', async () => {
        const file = $('psychItemMedia').files?.[0];
        if (!file) { $('psychMediaFeedback').textContent = 'Pilih gambar terlebih dahulu.'; return; }

        const optionKey = $('psychMediaOptionKey').value.trim().toUpperCase();
        let optionTarget = null;
        try {
            if (optionKey !== '') {
                const options = parseJson('psychItemOptions');
                const matches = options.filter(option =>
                    String(option?.option_key ?? '').trim().toUpperCase() === optionKey
                );
                if (matches.length !== 1) throw new Error('Kode opsi harus cocok dengan tepat satu option_key pada JSON opsi.');
                if (typeof matches[0].content_html !== 'string') throw new Error('content_html pada opsi harus berupa teks.');
                optionTarget = {options, option: matches[0]};
            }
        } catch (error) {
            $('psychMediaFeedback').textContent = error.message;
            return;
        }

        const form = new FormData(); form.append('file', file);
        const headers = {Accept: 'application/json'};
        headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
        $('psychUploadMedia').disabled = true;
        try {
            const response = await fetch(base.replace('/psychology', '/question-media'), {
                method: 'POST', credentials: 'same-origin', headers, body: form,
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || result?.ok !== true) throw new Error(result?.error?.message || 'Upload gambar gagal.');

            const token = '[[media:' + result.data.id + ']]';
            if (optionTarget) {
                optionTarget.option.content_html += (optionTarget.option.content_html ? '\n' : '') + token;
                $('psychItemOptions').value = JSON.stringify(optionTarget.options, null, 2);
                $('psychMediaFeedback').textContent = 'Gambar #' + result.data.id + ' disisipkan ke opsi ' + optionKey
                    + '. Simpan item untuk mengikat media ke revisi.';
            } else {
                const field = $('psychItemContent');
                const start = field.selectionStart ?? field.value.length;
                const end = field.selectionEnd ?? start;
                field.value = field.value.slice(0, start) + token + field.value.slice(end);
                field.focus(); field.selectionStart = field.selectionEnd = start + token.length;
                $('psychMediaFeedback').textContent = 'Gambar #' + result.data.id
                    + ' disisipkan ke konten item. Simpan item untuk mengikat media ke revisi.';
            }
            $('psychItemMedia').value = '';
        } catch (error) {
            $('psychMediaFeedback').textContent = error.message;
        } finally {
            $('psychUploadMedia').disabled = false;
        }
    });

    $('psychItemForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            const options = parseJson('psychItemOptions');
            const scoreMap = parseJson('psychItemScoreMap');
            const dimensionMap = parseJson('psychItemDimensionMap');
            const data = await api(base + '/versions/' + versionId + '/items/create', 'POST', {
                section_id: Number($('psychItemSection').value), stable_key: $('psychItemKey').value.trim(),
                item_type: $('psychItemType').value.trim(), content_html: $('psychItemContent').value,
                sequence_no: Number($('psychItemOrder').value), max_point: Number($('psychItemMaxPoint').value),
                options, score_map, dimension_map: dimensionMap, reverse_scoring: false,
            });
            await selectVersion(versionId);
            $('psychItemKey').value = ''; $('psychItemContent').value = '';
            feedback('Item #' + data.psych_item_id + ' berhasil ditambahkan.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychNormForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            await api(base + '/versions/' + versionId + '/norms', 'POST', {
                dimension_id: $('psychNormDimension').value ? Number($('psychNormDimension').value) : null,
                norm_group: $('psychNormGroup').value, min_score: $('psychNormMin').value === '' ? null : Number($('psychNormMin').value),
                max_score: $('psychNormMax').value === '' ? null : Number($('psychNormMax').value),
                category: $('psychNormCategory').value.trim(), interpretation: $('psychNormInterpretation').value,
                sort_order: Number($('psychNormOrder').value),
            });
            await selectVersion(versionId); $('psychNormForm').reset(); $('psychNormOrder').value = '1';
            feedback('Norma ditambahkan ke versi ini.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychPreflight').addEventListener('click', async () => {
        try {
            const result = await api(base + '/versions/' + requireVersion() + '/preflight');
            $('psychPreflightResult').replaceChildren();
            const summary = document.createElement('div');
            summary.className = result.pass ? 'text-success fw-semibold' : 'text-danger fw-semibold';
            summary.textContent = result.pass ? 'Preflight PASS' : 'Preflight belum lulus';
            $('psychPreflightResult').append(summary);
            for (const error of result.errors || []) {
                const line = document.createElement('div'); line.className = 'text-danger';
                line.textContent = '• ' + error;
                $('psychPreflightResult').append(line);
            }
            for (const warning of result.warnings || []) {
                const line = document.createElement('div'); line.className = 'text-warning';
                line.textContent = 'Perhatian: ' + warning;
                $('psychPreflightResult').append(line);
            }
            feedback(result.pass ? 'Struktur instrumen siap dipublikasikan.' : 'Lengkapi temuan preflight.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychPublish').addEventListener('click', async () => {
        try {
            if (!window.confirm('Publikasikan versi ini? Setelah READY, struktur dan item tidak dapat diubah. Perubahan berikutnya harus melalui versi baru.')) return;
            const instrumentId = Number(state.instrument.id);
            const versionId = requireVersion();
            const result = await api(base + '/versions/' + versionId + '/publish', 'POST', {});
            await loadInstruments(); await selectInstrument(instrumentId);
            $('psychVersion').value = String(result.version_id); await selectVersion(result.version_id);
            feedback('Versi instrumen berhasil dipublikasikan.');
        } catch (error) { feedback(error.message, true); }
    });

    loadKegiatan().then(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('kegiatan_id')) $('psychKegiatan').value = params.get('kegiatan_id');
        if (currentKegiatanId()) return loadInstruments();
    }).catch(error => feedback(error.message, true));
})();
