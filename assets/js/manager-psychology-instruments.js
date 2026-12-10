(() => {
    'use strict';
    const app = document.getElementById('psychInstrumentApp');
    if (!app) return;
    const $ = id => document.getElementById(id);
    const base = app.dataset.api;
    const state = {kegiatan: [], instruments: [], instrument: null, version: null, detail: null, importJob: null};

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
    const itemTypeLabel = value => ({
        SINGLE_CHOICE: 'Pilihan Tunggal',
        MULTIPLE_CHOICE: 'Pilih Lebih dari Satu',
        LIKERT: 'Likert',
        FORCED_CHOICE: 'Forced-Choice',
        SELECT_ONE: 'Pilih Satu',
        MOST_LEAST: 'Sesuai / Tidak Sesuai',
        TEXT: 'Isian',
    })[String(value || '').trim().toUpperCase()] || String(value || '—');
    const sectionTypeLabel = value => ({
        OBJECTIVE: 'Pilihan Respons',
        WRITTEN: 'Isian / Uraian',
    })[String(value || '').trim().toUpperCase()] || String(value || '—');
    const responseModeLabel = value => ({
        SINGLE_CHOICE: 'Pilih satu',
        MULTIPLE_CHOICE: 'Pilih lebih dari satu',
        TEXT: 'Isian teks',
    })[String(value || '').trim().toUpperCase()] || String(value || '—');
    const updateItemTypeHelp = () => {
        const help = {
            SINGLE_CHOICE: 'Peserta memilih satu jawaban dari pilihan yang tersedia.',
            MULTIPLE_CHOICE: 'Peserta dapat memilih lebih dari satu jawaban.',
            LIKERT: 'Gunakan pilihan respons bertingkat sesuai skala instrumen, misalnya Sangat Tidak Sesuai sampai Sangat Sesuai.',
            FORCED_CHOICE: 'Format V1: peserta memilih satu pernyataan dari beberapa pilihan; bukan pemeringkatan pasangan.',
            SELECT_ONE: 'Peserta memilih tepat satu pilihan jawaban.',
            MOST_LEAST: 'Peserta memilih satu pernyataan dengan tombol Sesuai dan satu dengan tombol Tidak Sesuai. Pernyataan yang sama tidak boleh dipilih dua kali.',
            TEXT: 'Peserta mengisi jawaban dalam bentuk teks.',
        };
        const node = $('psychItemTypeHelp');
        if (node) node.textContent = help[$('psychItemType').value] || 'Pilih format butir sesuai cara peserta memberikan respons.';
    };
    const wizardSteps = {
        1: {label:'Bagian', hint:'Tentukan bagian, cara menjawab, petunjuk, dan jumlah butir yang direncanakan.', target:'psychWizardSections'},
        2: {label:'Dimensi', hint:'Daftarkan dimensi pengukuran yang akan digunakan untuk memetakan skor.', target:'psychWizardDimensions'},
        3: {label:'Penskoran', hint:'Periksa model MATRIX/MANUAL pada identitas instrumen dan atur normalisasi bila diperlukan.', target:'psychWizardScoring'},
        4: {label:'Ringkasan', hint:'Periksa kelengkapan struktur sebelum melanjutkan ke penyusunan butir.', target:null},
    };
    let activeWizardStep = 1;
    const renderWizardSummary = () => {
        const host = $('psychWizardSummary');
        if (!host) return;
        host.replaceChildren();
        const detail = state.detail || {};
        const sections = detail.sections || [];
        const dimensions = detail.dimensions || [];
        const totalPlanned = sections.reduce((sum, section) => {
            let meta = {};
            try { meta = JSON.parse(section.metadata_json || '{}'); } catch (_) {}
            return sum + Math.max(1, Math.min(200, Number(meta.planned_item_count || 5)));
        }, 0);
        const totalItems = sections.reduce((sum, section) => sum + (section.items || []).length, 0);
        const checks = [
            {label:'Identitas instrumen', ok:Boolean(detail.identity?.category && detail.identity?.purpose)},
            {label:'Minimal satu bagian', ok:sections.length > 0},
            {label:'Minimal satu dimensi', ok:dimensions.length > 0},
            {label:'Rencana butir maksimal 200', ok:totalPlanned <= 200},
            {label:'Model penskoran tersedia', ok:['MATRIX','MANUAL'].includes(detail.scoring_model)},
        ];
        const table=document.createElement('div'); table.className='table-responsive';
        const rows=document.createElement('table'); rows.className='table table-sm align-middle mb-2';
        const body=document.createElement('tbody');
        const addRow=(label,value)=>{const tr=document.createElement('tr');const th=document.createElement('th');th.textContent=label;const td=document.createElement('td');td.textContent=value;tr.append(th,td);body.append(tr);};
        addRow('Instrumen',detail.instrument_name || state.instrument?.nama || '—');
        const categories={KEPRIBADIAN:'Kepribadian',MINAT:'Minat',SIKAP:'Sikap',MOTIVASI:'Motivasi',GAYA_KEBIASAAN_BELAJAR:'Gaya dan Kebiasaan Belajar'};
        addRow('Kategori',categories[detail.identity?.category] || 'Belum diatur');
        addRow('Tujuan',detail.identity?.purpose || 'Belum diisi');
        addRow('Bagian',String(sections.length));
        addRow('Dimensi',String(dimensions.length));
        addRow('Rencana butir',String(totalPlanned) + ' (sudah dibuat: ' + totalItems + ')');
        addRow('Model penskoran',detail.scoring_model === 'MANUAL' ? 'Manual' : detail.scoring_model === 'MATRIX' ? 'Matriks' : 'Belum diatur');
        table.append(rows);rows.append(body);host.append(table);
        if (state.version?.status === 'DRAFT' && !detail.locked_at) {
            const identityCard=document.createElement('section'); identityCard.className='border rounded p-3 mb-3';
            const identityTitle=document.createElement('h3'); identityTitle.className='fs-6'; identityTitle.textContent='Perbarui Identitas Instrumen';
            const identityForm=document.createElement('form'); identityForm.className='row g-2'; identityForm.id='psychIdentityEditForm';
            identityForm.innerHTML='<div class="col-md-5"><label class="form-label small" for="psychIdentityCategory">Kategori</label><select class="form-select form-select-sm" id="psychIdentityCategory" required><option value="">Pilih kategori</option><option value="KEPRIBADIAN">Kepribadian</option><option value="MINAT">Minat</option><option value="SIKAP">Sikap</option><option value="MOTIVASI">Motivasi</option><option value="GAYA_KEBIASAAN_BELAJAR">Gaya dan Kebiasaan Belajar</option></select></div><div class="col-md-7"><label class="form-label small" for="psychIdentityPurpose">Tujuan / Kegunaan</label><textarea class="form-control form-control-sm" id="psychIdentityPurpose" rows="2" maxlength="2000" required></textarea></div><div class="col-12"><button class="btn btn-outline-primary btn-sm" type="submit">Simpan Identitas</button><span class="small text-secondary ms-2">Hanya tersedia selama versi masih DRAFT dan belum terkunci.</span></div>';
            identityForm.querySelector('#psychIdentityCategory').value=detail.identity?.category || '';
            identityForm.querySelector('#psychIdentityPurpose').value=detail.identity?.purpose || '';
            identityForm.addEventListener('submit',async event=>{
                event.preventDefault();
                try {
                    await api(base+'/versions/'+requireVersion()+'/identity','PUT',{
                        category:identityForm.querySelector('#psychIdentityCategory').value,
                        purpose:identityForm.querySelector('#psychIdentityPurpose').value.trim()
                    });
                    await selectVersion(requireVersion());
                    feedback('Identitas instrumen berhasil diperbarui.');
                } catch(error) { feedback(error.message,true); }
            });
            identityCard.append(identityTitle,identityForm); host.append(identityCard);
        }
        dimensions.forEach(dimension=>{
            const p=document.createElement('p');p.className='small mb-1';
            p.textContent='Dimensi '+dimension.code+' · '+dimension.name;
            host.append(p);
        });
        sections.forEach(section=>{
            const meta=(()=>{try{return JSON.parse(section.metadata_json||'{}')}catch(_){return {}}})();
            const p=document.createElement('p');p.className='small mb-1';
            p.textContent=section.name+' · '+sectionTypeLabel(section.section_type)+' · rencana '+(meta.planned_item_count||5)+' butir · '+(section.items||[]).length+' sudah dibuat';
            host.append(p);
        });
        checks.forEach((check,index)=>{
            const line=document.createElement('div');line.className='d-flex flex-wrap align-items-center gap-2 small mb-2';
            const status=document.createElement('span');status.className=check.ok?'text-success':'text-danger';
            status.textContent=(check.ok?'✓ ':'• ')+check.label;line.append(status);
            if(!check.ok){
                const fix=document.createElement('button');fix.type='button';fix.className='btn btn-outline-secondary btn-sm py-0';
                fix.textContent='Perbaiki';fix.addEventListener('click',()=>{
                    if(index===0){$('psychIdentityEditForm')?.scrollIntoView({behavior:'smooth',block:'center'});$('psychIdentityCategory')?.focus();}
                    else setWizardStep(index===1?1:index===2?2:1);
                });
                line.append(fix);
            }
            host.append(line);
        });
        const ready=checks.every(x=>x.ok);
        const note=document.createElement('div');note.className='alert '+(ready?'alert-success':'alert-warning')+' py-2 mt-2 mb-0 small';
        note.textContent=ready?'Struktur dasar siap. Lanjutkan penyusunan butir melalui Editor Manual atau Template Word.':'Lengkapi hal yang belum terpenuhi pada tahap terkait sebelum membuat template atau melanjutkan preflight.';
        host.append(note);
    };
    const setWizardStep = step => {
        activeWizardStep=Math.max(1,Math.min(4,Number(step)||1));
        const isSummary=activeWizardStep===4;
        ['psychWizardSections','psychWizardDimensions','psychWizardScoring'].forEach((id,index)=>{
            const node=$(id); if(node) node.hidden=!isSummary && index+1!==activeWizardStep;
        });
        const summary=$('psychWizardSummary'); if(summary) summary.classList.toggle('d-none',!isSummary);
        ['psychImportPanel','psychWizardManualEditor','psychWizardItems'].forEach(id=>{const node=$(id);if(node)node.hidden=!isSummary;});
        const hint=$('psychWizardHint'); if(hint) hint.textContent=wizardSteps[activeWizardStep].hint;
        $('psychWizardProgress').textContent='Tahap '+activeWizardStep+' dari 4 · '+wizardSteps[activeWizardStep].label;
        document.querySelectorAll('[data-psych-wizard]').forEach(button=>{
            const active=Number(button.dataset.psychWizard)===activeWizardStep;
            button.classList.toggle('btn-primary',active);button.classList.toggle('btn-outline-primary',!active);
            button.setAttribute('aria-current',active?'step':'false');
        });
        if(isSummary) renderWizardSummary();
    };
    const updateWordTemplateLink = () => {
        const link = $('psychWordTemplateLink');
        if (!link) return;
        const sections = state.detail?.sections || [];
        const dimensions = state.detail?.dimensions || [];
        const plannedTotal = sections.reduce((sum, section) => {
            let metadata = {};
            try { metadata = JSON.parse(section.metadata_json || '{}'); } catch (_) {}
            return sum + Math.max(1, Math.min(200, Number(metadata.planned_item_count || 5)));
        }, 0);
        const available = Boolean(state.version && state.version.status === 'DRAFT' && !state.detail?.locked_at
            && sections.length > 0 && dimensions.length > 0 && plannedTotal <= 200);
        if (available) {
            link.href = base + '/versions/' + encodeURIComponent(state.version.id) + '/import-template/docx';
            link.classList.remove('disabled');
            link.setAttribute('aria-disabled', 'false');
            link.textContent = 'Template Word';
        } else {
            link.href = '#';
            link.classList.add('disabled');
            link.setAttribute('aria-disabled', 'true');
            link.textContent = state.version?.status === 'DRAFT' && !state.detail?.locked_at
                ? (plannedTotal > 200 ? 'Template Word (jumlah butir melebihi 200)' : 'Template Word (lengkapi Bagian & Dimensi)')
                : 'Template Word (pilih versi DRAFT)';
        }
    };
    const currentKegiatanId = () => Number($('psychKegiatan').value || 0);
    const selectedItemSectionType = () => {
        const section = (state.detail?.sections || []).find(item => Number(item.id) === Number($('psychItemSection').value));
        return String(section?.section_type || 'OBJECTIVE');
    };
    const renderMediaPreview = (host, content) => {
        host.replaceChildren();
        const ids = [...new Set([...String(content || '').matchAll(/\[\[media:([1-9][0-9]{0,18})\]\]/g)].map(match => match[1]))];
        if (!ids.length) {
            const empty = document.createElement('span');
            empty.className = 'small text-secondary';
            empty.textContent = 'Belum ada gambar yang disisipkan.';
            host.append(empty);
            return;
        }
        for (const id of ids) {
            const figure = document.createElement('figure');
            figure.className = 'border rounded p-2 mb-0';
            figure.style.width = 'min(100%, 220px)';
            const image = document.createElement('img');
            image.src = base.replace('/psychology', '/question-media') + '/' + encodeURIComponent(id);
            image.alt = 'Pratinjau media #' + id;
            image.loading = 'lazy';
            image.className = 'img-fluid rounded';
            image.style.maxHeight = '150px';
            image.style.objectFit = 'contain';
            image.addEventListener('error', () => {
                figure.replaceChildren();
                const failed = document.createElement('span');
                failed.className = 'small text-danger';
                failed.textContent = 'Media #' + id + ' tidak dapat dimuat.';
                figure.append(failed);
            }, {once:true});
            const caption = document.createElement('figcaption');
            caption.className = 'small text-secondary mt-1';
            caption.textContent = 'Media #' + id;
            figure.append(image, caption);
            host.append(figure);
        }
    };

    const syncItemSectionMode = () => {
        const objective = selectedItemSectionType() === 'OBJECTIVE';
        const manualScoring = state.detail?.scoring_model === 'MANUAL';
        $('psychOptionEditor').closest('.border').hidden = !objective;
        $('psychScoreEditor').closest('.border').hidden = !objective || manualScoring;
        $('psychAddOption').disabled = !objective || !state.version || state.version.status !== 'DRAFT';
        if (!objective) {
            $('psychItemOptions').value = '[]';
            $('psychItemScoreMap').value = '[]';
        } else if (manualScoring) {
            $('psychItemScoreMap').value = '[]';
            if (!readOptions().length) {
                $('psychItemOptions').value = '[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]';
            }
        } else if (!readOptions().length) {
            $('psychItemOptions').value = '[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]';
        }
        syncOptionEditor();
    };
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
        $('psychImportUpload').disabled = !enabled;
        updateWordTemplateLink();
    };

    const renderImportJob = data => {
        state.importJob = data.job || null;
        const host = $('psychImportPreview');
        host.replaceChildren();
        if (!state.importJob) return;
        const job = state.importJob;
        const summary = document.createElement('div');
        summary.className = 'small mb-2';
        summary.textContent = 'Impor #' + job.id + ' · ' + job.original_filename + ' · ' + job.status
            + ' · Valid: ' + job.valid_rows + ' · Tidak valid: ' + job.invalid_rows;
        host.append(summary);
        if (job.status !== 'COMMITTED') {
            const discard = document.createElement('button');
            discard.type = 'button';
            discard.className = 'btn btn-sm btn-outline-danger mb-2';
            discard.textContent = 'Batalkan dan hapus job impor';
            discard.addEventListener('click', async () => {
                if (!window.confirm('Batalkan job impor ini? Semua baris staging akan dihapus. Gambar hanya akan dihapus jika tidak dipakai oleh revisi atau job lain.')) return;
                discard.disabled = true;
                try {
                    await api(base + '/versions/' + requireVersion() + '/imports/' + job.id, 'DELETE', {});
                    state.importJob = null;
                    host.replaceChildren();
                    $('psychImportFeedback').textContent = 'Job impor dibatalkan. Aset media yang tidak lagi digunakan telah dibersihkan.';
                } catch (error) {
                    discard.disabled = false;
                    $('psychImportFeedback').textContent = error.message;
                }
            });
            host.append(discard);
        }
        const table = document.createElement('div');
        table.className = 'table-responsive';
        const rows = document.createElement('table');
        rows.className = 'table table-sm table-bordered align-middle';
        const thead = document.createElement('thead');
        const header = document.createElement('tr');
        ['Baris','Bagian','Kode Butir','Format Butir','Status','Media','Temuan','Aksi'].forEach(label => {
            const th = document.createElement('th'); th.textContent = label; header.append(th);
        });
        thead.append(header); rows.append(thead);
        const tbody = document.createElement('tbody');
        for (const item of data.items || []) {
            const payload = item.payload || {};
            const tr = document.createElement('tr');
            [item.row_no, payload.section_key || '', payload.stable_key || '', itemTypeLabel(payload.item_type), item.validation_status || '']
                .forEach(value => {
                    const td = document.createElement('td'); td.textContent = String(value); tr.append(td);
                });
            const mediaCell = document.createElement('td');
            const mediaIds = [...new Set([...String(payload.content_html || '').matchAll(/\[\[media:([1-9][0-9]{0,18})\]\]/g)].map(match => match[1]))];
            if (mediaIds.length) renderMediaPreview(mediaCell, payload.content_html);
            else mediaCell.textContent = '—';
            tr.append(mediaCell);
            const errorsCell = document.createElement('td');
            errorsCell.textContent = (item.errors || []).join(' ');
            tr.append(errorsCell);
            const action = document.createElement('td');
            if (job.status !== 'COMMITTED') {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-sm ' + (item.excluded_at ? 'btn-outline-success' : 'btn-outline-danger');
                button.textContent = item.excluded_at ? 'Pulihkan' : 'Kecualikan';
                button.addEventListener('click', async () => {
                    try {
                        const verb = item.excluded_at ? 'include' : 'exclude';
                        const refreshed = await api(base + '/versions/' + requireVersion() + '/imports/' + job.id
                            + '/items/' + item.id + '/' + verb, 'POST', {});
                        renderImportJob(refreshed);
                    } catch (error) { $('psychImportFeedback').textContent = error.message; }
                });
                action.append(button);
            }
            tr.append(action); tbody.append(tr);
        }
        rows.append(tbody); table.append(rows); host.append(table);
        if (job.status !== 'COMMITTED' && Number(job.valid_rows) > 0 && Number(job.invalid_rows) === 0) {
            const commit = document.createElement('button');
            commit.type = 'button'; commit.className = 'btn btn-cbt-primary btn-sm';
            commit.textContent = 'Commit ' + job.valid_rows + ' Item Valid';
            commit.addEventListener('click', async () => {
                if (!window.confirm('Commit semua item valid ke versi ini? Tindakan ini tidak dapat dibatalkan.')) return;
                commit.disabled = true;
                try {
                    const result = await api(base + '/versions/' + requireVersion() + '/imports/' + job.id + '/commit', 'POST', {});
                    $('psychImportFeedback').textContent = 'Import berhasil: ' + result.committed_items + ' item ditambahkan.';
                    const refreshed = await api(base + '/versions/' + requireVersion() + '/imports/' + job.id);
                    renderImportJob(refreshed);
                    await selectVersion(requireVersion());
                } catch (error) {
                    $('psychImportFeedback').textContent = error.message;
                    commit.disabled = false;
                }
            });
            host.append(commit);
        } else if (job.status === 'COMMITTED') {
            const done = document.createElement('span'); done.className = 'text-success small fw-semibold';
            done.textContent = 'Import sudah di-commit.'; host.append(done);
        }
    };

    const loadImportJobs = async versionId => {
        $('psychImportPreview').replaceChildren();
        state.importJob = null;
        if (!versionId) return;
        const data = await api(base + '/versions/' + versionId + '/imports');
        if (data.items?.length) {
            const latest = data.items[0];
            const detail = await api(base + '/versions/' + versionId + '/imports/' + latest.id);
            renderImportJob(detail);
        }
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
        $('psychImportPreview').replaceChildren();
        $('psychImportFeedback').textContent = '';
        state.importJob = null;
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
            const categoryLabels = {
                KEPRIBADIAN: 'Kepribadian', MINAT: 'Minat', SIKAP: 'Sikap',
                MOTIVASI: 'Motivasi', GAYA_KEBIASAAN_BELAJAR: 'Gaya dan Kebiasaan Belajar',
            };
            button.textContent = instrument.nama + ' · ' + (categoryLabels[instrument.category] || 'Kategori belum diatur')
                + ' · ' + (instrument.status || 'DRAFT');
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
        renderWizardSummary();
        await loadImportJobs(Number(id));
    };

    const readOptions = () => parseJson('psychItemOptions');
    const readScoreMap = () => parseJson('psychItemScoreMap');
    const readDimensionMap = () => parseJson('psychItemDimensionMap');
    const syncOptionEditor = () => {
        const host = $('psychOptionEditor');
        host.replaceChildren();
        const options = readOptions();
        options.forEach((option, index) => {
            const row = document.createElement('div');
            row.className = 'row g-2 align-items-end border-bottom pb-2';
            const keyWrap = document.createElement('div'); keyWrap.className = 'col-sm-3';
            const keyLabel = document.createElement('label'); keyLabel.className = 'form-label small'; keyLabel.textContent = 'Kode opsi';
            const key = document.createElement('input'); key.className = 'form-control form-control-sm'; key.value = option.option_key || ''; key.maxLength = 64;
            key.addEventListener('input', () => {
                const previousKey = String(options[index].option_key || '').trim().toUpperCase();
                const nextKey = key.value.trim().toUpperCase();
                const scoreRows = readScoreMap();
                for (const scoreRow of scoreRows) {
                    if (String(scoreRow.option_key || '').trim().toUpperCase() === previousKey) {
                        scoreRow.option_key = nextKey;
                    }
                }
                options[index].option_key = nextKey;
                $('psychItemOptions').value = JSON.stringify(options);
                $('psychItemScoreMap').value = JSON.stringify(scoreRows);
                syncScoreEditor();
            });
            keyWrap.append(keyLabel,key);
            const contentWrap = document.createElement('div'); contentWrap.className = 'col-sm';
            const contentLabel = document.createElement('label'); contentLabel.className = 'form-label small'; contentLabel.textContent = 'Konten opsi (teks/HTML)';
            const content = document.createElement('textarea'); content.className = 'form-control form-control-sm'; content.rows = 2; content.value = option.content_html || '';
            content.addEventListener('input', () => { options[index].content_html = content.value; $('psychItemOptions').value = JSON.stringify(options); });
            const mediaPreview = document.createElement('div'); mediaPreview.className = 'd-flex flex-wrap gap-2 mt-2';
            renderMediaPreview(mediaPreview, option.content_html || '');
            content.addEventListener('input', () => renderMediaPreview(mediaPreview, content.value));
            contentWrap.append(contentLabel,content,mediaPreview);
            const action = document.createElement('div'); action.className = 'col-sm-auto';
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn btn-outline-danger btn-sm'; remove.textContent = 'Hapus';
            remove.addEventListener('click', () => { options.splice(index,1); $('psychItemOptions').value = JSON.stringify(options); syncOptionEditor(); syncScoreEditor(); });
            action.append(remove); row.append(keyWrap,contentWrap,action); host.append(row);
        });
        syncScoreEditor();
    };
    const syncScoreEditor = () => {
        const host = $('psychScoreEditor'); if (!host) return;
        host.replaceChildren();
        const options = readOptions();
        if (state.detail?.scoring_model === 'MANUAL') {
            $('psychItemScoreMap').value = '[]';
            host.textContent = 'Model MANUAL: matriks skor tidak digunakan. Skor pilihan diberikan melalui mekanisme penilaian manual.';
            return;
        }
        const dimensions = state.detail?.dimensions || [];
        if (!options.length || !dimensions.length) {
            host.textContent = options.length ? 'Tambahkan dimensi pada versi untuk mengatur matriks skor.' : 'Tambahkan opsi untuk membuat matriks skor.';
            $('psychItemScoreMap').value = '[]'; return;
        }
        let rows = readScoreMap();
        const keySet = new Set(options.map(option => String(option.option_key || '').trim().toUpperCase()));
        const dimSet = new Set(dimensions.map(dim => Number(dim.id)));
        rows = rows.filter(row => keySet.has(String(row.option_key || '').toUpperCase()) && dimSet.has(Number(row.dimension_id)));
        for (const option of options) for (const dim of dimensions) {
            if (!rows.some(row => String(row.option_key).toUpperCase() === String(option.option_key).toUpperCase() && Number(row.dimension_id) === Number(dim.id))) {
                rows.push({option_key: String(option.option_key || '').toUpperCase(), dimension_id:Number(dim.id), points:0, response_role:'SELECT'});
            }
        }
        $('psychItemScoreMap').value = JSON.stringify(rows);
        options.forEach(option => {
            const group = document.createElement('div'); group.className = 'border rounded p-2';
            const heading = document.createElement('div'); heading.className = 'fw-semibold small mb-2'; heading.textContent = 'Opsi ' + (option.option_key || '(kode belum diisi)');
            group.append(heading);
            dimensions.forEach(dim => {
                const row = document.createElement('div'); row.className = 'row g-2 align-items-center mb-1';
                const label = document.createElement('div'); label.className = 'col-md-4 small'; label.textContent = dim.code + ' · ' + dim.name;
                const score = rows.find(item => String(item.option_key).toUpperCase() === String(option.option_key).toUpperCase() && Number(item.dimension_id) === Number(dim.id));
                const pointsWrap = document.createElement('div'); pointsWrap.className = 'col-6 col-md-3';
                const points = document.createElement('input'); points.type = 'number'; points.step = '0.01'; points.className = 'form-control form-control-sm'; points.value = score?.points ?? 0; points.setAttribute('aria-label','Poin ' + dim.name);
                points.addEventListener('input', () => { score.points = points.value === '' ? 0 : Number(points.value); $('psychItemScoreMap').value = JSON.stringify(rows); });
                pointsWrap.append(points);
                const roleWrap = document.createElement('div'); roleWrap.className = 'col-6 col-md-5';
                const role = document.createElement('select'); role.className = 'form-select form-select-sm'; role.setAttribute('aria-label','Peran skor ' + dim.name);
                const roleOptions = $('psychItemType').value === 'MOST_LEAST'
                ? [['SELECT','Dipilih'],['IGNORE','Abaikan']]
                : [['SELECT','Dipilih'],['REVERSE','Dibalik'],['IGNORE','Abaikan']];
            roleOptions.forEach(([value,labelText]) => role.add(new Option(labelText,value)));
                role.value = score?.response_role || 'SELECT';
                role.addEventListener('change', () => { score.response_role = role.value; $('psychItemScoreMap').value = JSON.stringify(rows); });
                roleWrap.append(role); row.append(label,pointsWrap,roleWrap); group.append(row);
            });
            host.append(group);
        });
    };
    const syncDimensionMapEditor = () => {
        const host = $('psychDimensionMapEditor'); if (!host) return;
        host.replaceChildren();
        const dimensions = state.detail?.dimensions || [];
        let rows = readDimensionMap();
        dimensions.forEach(dim => {
            const existing = rows.find(row => Number(row.dimension_id) === Number(dim.id));
            const col = document.createElement('div'); col.className = 'col-md-6';
            const label = document.createElement('label'); label.className = 'form-label small'; label.textContent = dim.code + ' · ' + dim.name + ' (%)';
            const input = document.createElement('input'); input.type = 'number'; input.min = '0'; input.max = '100'; input.step = '0.01'; input.className = 'form-control form-control-sm'; input.value = existing?.weight_percent ?? '';
            input.addEventListener('input', () => {
                rows = rows.filter(row => Number(row.dimension_id) !== Number(dim.id));
                if (input.value !== '') rows.push({dimension_id:Number(dim.id),weight_percent:Number(input.value)});
                $('psychItemDimensionMap').value = JSON.stringify(rows);
            });
            col.append(label,input); host.append(col);
        });
    };
    const renderDetail = () => {
        const detail = state.detail;
        $('psychVersionDetail').replaceChildren();
        if (!detail) return;
        const dims = detail.dimensions || [];
        $('psychNormDimension').replaceChildren(new Option('Total instrumen', ''),
            ...dims.map(item => new Option(item.code + ' · ' + item.name, item.id)));
        const sections = detail.sections || [];
        $('psychItemSection').replaceChildren(new Option('Pilih Bagian', ''),
            ...sections.map(item => new Option(item.name + ' · ' + sectionTypeLabel(item.section_type), item.id)));
        const wrapper = document.createElement('div');
        const plannedTotal = sections.reduce((sum, section) => {
            let metadata = {};
            try { metadata = JSON.parse(section.metadata_json || '{}'); } catch (_) {}
            return sum + Math.max(1, Math.min(200, Number(metadata.planned_item_count || 5)));
        }, 0);
        const enteredTotal = sections.reduce((sum, section) => sum + (section.items || []).length, 0);
        const readiness = document.createElement('div');
        readiness.className = 'alert alert-light border small mb-3';
        readiness.textContent = 'Persiapan Template: ' + sections.length + ' bagian · '
            + dims.length + ' dimensi · ' + plannedTotal + ' butir direncanakan · '
            + enteredTotal + ' butir sudah tersedia. Template Word aktif setelah minimal satu bagian dan satu dimensi dibuat.';
        wrapper.append(readiness);
        for (const section of sections) {
            const card = document.createElement('div');
            card.className = 'border rounded p-3 mb-2';
            const title = document.createElement('div');
            title.className = 'fw-semibold';
            title.textContent = section.sort_order + '. ' + section.name + ' · ' + sectionTypeLabel(section.section_type) + ' · ' + responseModeLabel(section.response_mode);
            const sub = document.createElement('div');
            sub.className = 'small text-secondary';
            let sectionMetadata = {};
            try { sectionMetadata = JSON.parse(section.metadata_json || '{}'); } catch (_) {}
            const planned = Math.max(1, Math.min(200, Number(sectionMetadata.planned_item_count || 5)));
            sub.textContent = (section.items || []).length + ' dari ' + planned + ' butir direncanakan';
            const list = document.createElement('ol');
            list.className = 'small mb-0 mt-2';
            for (const item of section.items || []) {
                const li = document.createElement('li');
                const summary = document.createElement('div');
                summary.textContent = 'Kode Butir: ' + item.stable_key + ' · ' + itemTypeLabel(item.item_type) + ' · revisi #' + item.current_revision_no
                    + ' · ' + (item.options || []).length + ' opsi'
                    + ((item.dimension_map || []).length ? ' · dimensi ' + item.dimension_map.map(map => map.dimension_code + ' ' + map.weight_percent + '%').join(', ') : '');
                li.append(summary);
                const questionMedia = document.createElement('div');
                questionMedia.className = 'd-flex flex-wrap gap-2 my-2';
                renderMediaPreview(questionMedia, item.content_html || '');
                li.append(questionMedia);
                for (const option of item.options || []) {
                    const optionLine = document.createElement('div');
                    optionLine.className = 'small text-secondary mt-1';
                    optionLine.textContent = 'Opsi ' + option.option_key + ':';
                    const optionMedia = document.createElement('div');
                    optionMedia.className = 'd-flex flex-wrap gap-2 mb-2';
                    renderMediaPreview(optionMedia, option.content_html || '');
                    li.append(optionLine, optionMedia);
                }
                const history = document.createElement('details'); history.className = 'mt-1';
                const historyTitle = document.createElement('summary'); historyTitle.textContent = 'Riwayat revisi (' + (item.revision_history || []).length + ')';
                history.append(historyTitle);
                const historyList = document.createElement('ul'); historyList.className = 'small text-secondary mb-1';
                for (const revision of item.revision_history || []) {
                    const entry = document.createElement('li');
                    const current = Number(revision.revision_no) === Number(item.current_revision_no);
                    entry.textContent = 'R' + revision.revision_no + (current ? ' · aktif pada versi ini' : '')
                        + ' · ' + (revision.change_kind || 'CONTENT')
                        + (revision.change_note ? ' · ' + revision.change_note : '')
                        + (revision.created_at ? ' · ' + revision.created_at : '');
                    historyList.append(entry);
                }
                history.append(historyList); li.append(history);
                const edit = document.createElement('button'); edit.type = 'button'; edit.className = 'btn btn-outline-secondary btn-sm mt-1';
                edit.textContent = 'Buat Revisi'; edit.disabled = state.version?.status !== 'DRAFT';
                edit.addEventListener('click', () => {
                    $('psychItemSection').value = String(section.id);
                    $('psychItemKey').value = item.stable_key;
                    $('psychItemType').value = item.item_type;
                    $('psychItemOrder').value = String(item.sequence_no);
                    $('psychItemMaxPoint').value = String(item.max_point);
                    $('psychItemContent').value = item.content_html;
                    renderMediaPreview($('psychQuestionMediaPreview'), item.content_html);
                    $('psychItemReverseScoring').value = String(Number(item.reverse_scoring || 0));
                    $('psychRevisionNote').value = '';
                    $('psychItemOptions').value = JSON.stringify((item.options || []).map(option => ({option_key:option.option_key,content_html:option.content_html})));
                    $('psychItemScoreMap').value = JSON.stringify((item.scoring_matrix || []).map(row => ({option_key:row.option_key,dimension_id:Number(row.psych_dimension_id),points:Number(row.points),response_role:row.response_role})));
                    $('psychItemDimensionMap').value = JSON.stringify((item.dimension_map || []).map(row => ({dimension_id:Number(row.psych_dimension_id),weight_percent:Number(row.weight_percent)})));
                    syncOptionEditor(); syncDimensionMapEditor();
                    $('psychItemForm').scrollIntoView({behavior:'smooth',block:'start'});
                    updateItemTypeHelp();
                    feedback('Konten butir dimuat. Gunakan Kode Butir yang sama untuk membuat revisi.');
                });
                li.append(edit); list.append(li);
            }
            card.append(title, sub, list); wrapper.append(card);
        }
        if (!sections.length) wrapper.textContent = 'Belum ada bagian instrumen.';
        const dimensionLine = document.createElement('div');
        dimensionLine.className = 'small text-secondary mt-3';
        dimensionLine.textContent = 'Kode Dimensi: ' + dims.map(item => item.code + ' — ' + item.name).join(', ');
        wrapper.append(dimensionLine);
        syncItemSectionMode();
        syncDimensionMapEditor();
        const scoringConfig = detail.config_json ? JSON.parse(detail.config_json) : {};
        $('psychNormalizationFormula').value = scoringConfig?.scoring?.normalization?.formula || '';
        $('psychSaveScoringConfig').disabled = state.version?.status !== 'DRAFT' || Boolean(detail.locked_at);
        const norms = detail.norms || [];
        const normLine = document.createElement('div');
        normLine.className = 'small text-secondary mt-3 fw-semibold';
        normLine.textContent = 'Tabel norma versi (' + norms.length + ' baris) · pencocokan kunci populasi yang sama persis';
        wrapper.append(normLine);
        const normList = document.createElement('div');
        normList.className = 'table-responsive mt-1';
        if (norms.length) {
            const table = document.createElement('table');
            table.className = 'table table-sm table-bordered align-middle';
            const head = document.createElement('thead');
            const headerRow = document.createElement('tr');
            ['Populasi','Cakupan','Rentang skor','Kategori','Interpretasi'].forEach(label => {
                const th = document.createElement('th'); th.scope = 'col'; th.textContent = label; headerRow.append(th);
            });
            head.append(headerRow); table.append(head);
            const body = document.createElement('tbody');
            for (const norm of norms) {
                const row = document.createElement('tr');
                const values = [
                    norm.norm_group || 'UMUM',
                    norm.psych_dimension_id ? (dims.find(dim => Number(dim.id) === Number(norm.psych_dimension_id))?.code || 'Dimensi') : 'Total',
                    (norm.min_score === null ? '−∞' : norm.min_score) + ' s.d. ' + (norm.max_score === null ? '+∞' : norm.max_score),
                    norm.category || '',
                    norm.interpretation || ''
                ];
                values.forEach(value => { const cell = document.createElement('td'); cell.textContent = String(value); row.append(cell); });
                body.append(row);
            }
            table.append(body); normList.append(table);
        } else {
            normList.textContent = 'Belum ada norma yang ditambahkan.';
            normList.className += ' small text-secondary';
        }
        wrapper.append(normList);
        $('psychVersionDetail').append(wrapper);
    };

    const refreshSelected = async () => {
        if (!state.instrument) return loadInstruments();
        await loadInstruments();
        await selectInstrument(state.instrument.id);
    };

    $('psychAddOption').addEventListener('click', () => {
        const options = readOptions();
        const used = new Set(options.map(option => String(option.option_key || '').toUpperCase()));
        let suffix = String.fromCharCode(65 + options.length);
        let n = options.length;
        while (used.has(suffix) && n < 26) suffix = String.fromCharCode(65 + (++n));
        options.push({option_key: suffix, content_html: 'Pilihan ' + suffix});
        $('psychItemOptions').value = JSON.stringify(options);
        syncOptionEditor();
    });
    $('psychItemContent').addEventListener('input', () => renderMediaPreview($('psychQuestionMediaPreview'), $('psychItemContent').value));
    $('psychItemSection').addEventListener('change', syncItemSectionMode);
    $('psychKegiatan').addEventListener('change', () => loadInstruments().catch(error => feedback(error.message, true)));
    $('psychVersion').addEventListener('change', () => selectVersion($('psychVersion').value).catch(error => feedback(error.message, true)));

    $('psychImportForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            const file = $('psychImportFile').files?.[0];
            if (!file) throw new Error('Pilih Template Word (.docx) terlebih dahulu.');
            if (!/\.docx$/i.test(file.name)) throw new Error('Tes Psikologi V1 hanya menerima file Word (.docx).');
            if (file.size > 5 * 1024 * 1024) throw new Error('Ukuran file maksimal 5 MB.');
            const form = new FormData(); form.append('file', file);
            const headers = {Accept: 'application/json'};
            headers['X-CSRF-TOKEN'] = document.querySelector('meta[name="csrf-token"]').content;
            $('psychImportUpload').disabled = true;
            const response = await fetch(base + '/versions/' + versionId + '/imports', {
                method: 'POST', credentials: 'same-origin', headers, body: form,
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || result?.ok !== true) throw new Error(result?.error?.message || 'Upload impor gagal.');
            renderImportJob(result.data);
            $('psychImportFile').value = '';
            $('psychImportFeedback').textContent = 'File berhasil diparsing dan divalidasi. Periksa seluruh baris sebelum commit.';
        } catch (error) {
            $('psychImportFeedback').textContent = error.message;
        } finally {
            $('psychImportUpload').disabled = !state.version || state.version.status !== 'DRAFT';
        }
    });

    $('psychCreateForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            if (!currentKegiatanId()) throw new Error('Pilih Kegiatan Psikologis.');
            const data = await api(base + '/kegiatan/' + currentKegiatanId() + '/instruments', 'POST', {
                nama: $('psychName').value.trim(),
                category: $('psychCategory').value,
                purpose: $('psychPurpose').value.trim(),
                scoring_model: $('psychScoringModel').value,
                notes: $('psychNotes').value,
            });
            $('psychName').value = ''; $('psychPurpose').value = ''; $('psychCategory').value = ''; $('psychNotes').value = '';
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

    $('psychSectionType').addEventListener('change', () => {
        $('psychResponseMode').value = $('psychSectionType').value === 'WRITTEN' ? 'TEXT' : 'SINGLE_CHOICE';
    });
    $('psychSectionForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            await api(base + '/versions/' + versionId + '/sections', 'POST', {
                section_key: $('psychSectionKey').value.trim(), name: $('psychSectionName').value.trim(),
                section_type: $('psychSectionType').value, response_mode: $('psychResponseMode').value,
                planned_item_count: Number($('psychSectionPlannedCount').value),
                sort_order: Number($('psychSectionOrder').value), instructions_html: $('psychSectionInstructions').value,
                is_required: true,
            });
            await selectVersion(versionId); setWizardStep(1); $('psychSectionForm').reset();
            $('psychSectionOrder').value = '1'; $('psychSectionPlannedCount').value = '5'; $('psychResponseMode').value = 'SINGLE_CHOICE';
            feedback('Bagian instrumen ditambahkan.');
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
            await selectVersion(versionId); setWizardStep(2); $('psychDimensionForm').reset(); $('psychDimensionOrder').value = '1';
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
            renderMediaPreview($('psychQuestionMediaPreview'), $('psychItemContent').value);
            syncOptionEditor();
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
            const isWritten = selectedItemSectionType() === 'WRITTEN';
            const options = isWritten ? [] : readOptions();
            const scoreMap = isWritten || state.detail?.scoring_model === 'MANUAL' ? [] : readScoreMap();
            const dimensionMap = readDimensionMap();
            const versionItems = (state.detail?.sections || []).flatMap(section => section.items || []);
            const editing = versionItems.find(item => item.stable_key === $('psychItemKey').value.trim());
            const payload = {
                section_id: Number($('psychItemSection').value), stable_key: $('psychItemKey').value.trim(),
                psych_item_id: editing ? Number(editing.psych_item_id) : null,
                item_type: $('psychItemType').value.trim(), content_html: $('psychItemContent').value,
                sequence_no: Number($('psychItemOrder').value), max_point: Number($('psychItemMaxPoint').value),
                options, score_map, dimension_map: dimensionMap,
                reverse_scoring: $('psychItemReverseScoring').value === '1',
                change_note: $('psychRevisionNote').value.trim(),
            };
            const data = editing
                ? await api(base + '/versions/' + versionId + '/items/revise', 'PUT', payload)
                : await api(base + '/versions/' + versionId + '/items/create', 'POST', payload);
            await selectVersion(versionId);
            $('psychItemKey').value = ''; $('psychItemContent').value = '';
            renderMediaPreview($('psychQuestionMediaPreview'), '');
            $('psychItemReverseScoring').value = '0'; $('psychRevisionNote').value = '';
            feedback(editing
                ? 'Revisi butir #' + data.psych_item_revision_id + ' tersimpan; revisi sebelumnya tetap ada.'
                : 'Butir #' + data.psych_item_id + ' berhasil ditambahkan.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychScoringConfigForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            if (state.version?.status !== 'DRAFT' || state.detail?.locked_at) {
                throw new Error('Kebijakan scoring hanya dapat diubah pada versi DRAFT yang belum terkunci.');
            }
            const formula = $('psychNormalizationFormula').value;
            await api(base + '/versions/' + versionId + '/scoring-config', 'PUT', {
                scoring: {normalization: {formula}},
            });
            await selectVersion(versionId);
            feedback(formula
                ? 'Formula normalisasi PERCENT_OF_MAX disimpan pada versi instrumen.'
                : 'Normalisasi skor dinonaktifkan pada versi instrumen.');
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

    $('psychItemType').addEventListener('change', updateItemTypeHelp);
    updateItemTypeHelp();
    $('psychItemType').addEventListener('change', updateItemTypeHelp);
    updateItemTypeHelp();
    syncOptionEditor();
    loadKegiatan().then(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('kegiatan_id')) $('psychKegiatan').value = params.get('kegiatan_id');
        if (currentKegiatanId()) return loadInstruments();
    }).catch(error => feedback(error.message, true));
})();
