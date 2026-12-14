(() => {
    'use strict';
    const app = document.getElementById('psychInstrumentApp');
    if (!app) return;
    const $ = id => document.getElementById(id);
    const base = app.dataset.api;
    const state = {kegiatan: [], instruments: [], instrument: null, version: null, detail: null, importJob: null, hasStagedImports: false, scoringModelConfirmed: false, preflightPassed: false, authoringStep: 'identity'};

    const setAuthoringStep = step => {
        const allowed = ['identity', 'sections', 'dimensions', 'scoring', 'summary', 'template', 'import', 'preflight'];
        let active = allowed.includes(step) ? step : 'identity';
        const hasInstrumentVersion = Boolean(state.instrument && state.version);
        const sections = state.detail?.sections || [];
        const dimensions = state.detail?.dimensions || [];
        if (active !== 'identity' && !hasInstrumentVersion) {
            feedback('Buat atau pilih instrumen beserta versinya terlebih dahulu.');
            active = 'identity';
        } else if (['dimensions', 'scoring', 'template', 'import'].includes(active) && !sections.length) {
            feedback('Tambahkan minimal satu Bagian terlebih dahulu.');
            active = 'sections';
        } else if (['scoring', 'template', 'import'].includes(active) && !dimensions.length) {
            feedback('Tambahkan minimal satu Dimensi Pengukuran terlebih dahulu.');
            active = 'dimensions';
        } else if (['summary', 'template', 'import'].includes(active) && !state.scoringModelConfirmed) {
            feedback('Pilih dan simpan model penskoran pada tahap 4 terlebih dahulu.');
            active = 'scoring';
        }
        state.authoringStep = active;
        app.querySelectorAll('[data-psych-step-panel]').forEach(panel => {
            const visible = panel.dataset.psychStepPanel === active;
            panel.hidden = !visible;
            panel.classList.toggle('d-none', !visible);
        });
        const identityColumn = app.querySelector('[data-psych-step-identity-column]');
        const instrumentColumn = app.querySelector('[data-psych-step-instrument-column]');
        const identityVisible = active === 'identity';
        if (identityColumn) {
            identityColumn.hidden = !identityVisible;
            identityColumn.classList.toggle('d-none', !identityVisible);
        }
        if (instrumentColumn) {
            instrumentColumn.classList.toggle('col-xl-8', identityVisible);
            instrumentColumn.classList.toggle('col-xl-12', !identityVisible);
        }
        app.querySelectorAll('[data-psych-step-target]').forEach(button => {
            const selected = button.dataset.psychStepTarget === active;
            button.classList.toggle('btn-primary', selected);
            button.classList.toggle('btn-outline-primary', !selected);
            if (selected) button.setAttribute('aria-current', 'step');
            else button.removeAttribute('aria-current');
        });
    };
    app.querySelectorAll('[data-psych-step-target]').forEach(button => {
        button.addEventListener('click', () => setAuthoringStep(button.dataset.psychStepTarget));
    });
    setAuthoringStep('identity');

    const feedback = (message, error = false) => {
        $('psychFeedback').textContent = message || '';
        $('psychFeedback').className = 'cbt-inline-feedback mt-2' + (message ? (error ? ' is-error' : ' is-info') : '');
    };
    const syncIdentityForm = () => {
        const selected = Boolean(state.instrument);
        if (selected) {
            $('psychName').value = state.instrument.nama || '';
            $('psychCategory').value = state.instrument.category || 'PERSONALITY';
            $('psychNotes').value = state.instrument.notes || '';
        } else {
            $('psychName').value = '';
            $('psychCategory').value = 'PERSONALITY';
            $('psychNotes').value = '';
        }
        const submit = $('psychIdentitySubmit');
        submit.textContent = selected ? 'Simpan Identitas' : 'Buat Instrumen';
        submit.disabled = selected && (!state.version || state.version.status !== 'DRAFT');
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
    const selectedItemSectionType = () => {
        const section = (state.detail?.sections || []).find(item => Number(item.id) === Number($('psychItemSection').value));
        return String(section?.section_type || 'OBJECTIVE');
    };
    const selectedItemResponseMode = () => {
        const section = (state.detail?.sections || []).find(item => Number(item.id) === Number($('psychItemSection').value));
        return String(section?.response_mode || $('psychItemType').value || 'SELECT_ONE').toUpperCase();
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
        const matrixScoring = objective && state.version?.scoring_model !== 'MANUAL';
        const itemResponseMode = selectedItemResponseMode();
        $('psychOptionEditor').closest('.border').hidden = !objective;
        $('psychScoreEditor').closest('.border').hidden = !matrixScoring;
        $('psychReverseScoringField').hidden = !matrixScoring || itemResponseMode === 'MOST_LEAST';
        if ($('psychReverseScoringField').hidden) $('psychItemReverseScoring').value = '0';
        $('psychAddOption').disabled = !objective || !state.version || state.version.status !== 'DRAFT';
        if (!objective) {
            $('psychItemOptions').value = '[]';
            $('psychItemScoreMap').value = '[]';
        } else if (!matrixScoring) {
            $('psychItemScoreMap').value = '[]';
        } else if (!readOptions().length) {
            $('psychItemOptions').value = '[{"option_key":"A","content_html":"Pilihan A"},{"option_key":"B","content_html":"Pilihan B"}]';
        }
        syncOptionEditor();
    };
    const requireVersion = () => {
        if (!state.instrument || !state.version) throw new Error('Pilih Instrumen dan Versi terlebih dahulu.');
        if (state.version.status !== 'DRAFT' || state.detail?.locked_at) throw new Error('Versi tidak lagi DRAFT atau sudah terkunci. Buat versi DRAFT baru untuk perubahan.');
        return Number(state.version.id);
    };
    const syncScoringModelControls = () => {
        const select = $('psychScoringModel');
        const save = $('psychSaveScoringModel');
        if (!select || !save) return;
        const sections = state.detail?.sections || [];
        const assignedItems = sections.reduce((total, section) => total + (section.items || []).length, 0);
        const stagedImport = state.hasStagedImports || Boolean(state.importJob && state.importJob.status !== 'COMMITTED');
        const modelLocked = assignedItems > 0 || stagedImport;
        const draft = Boolean(state.version && state.version.status === 'DRAFT' && !state.detail?.locked_at);
        select.value = state.version?.scoring_model || 'MATRIX';
        select.disabled = !draft || modelLocked;
        save.disabled = !draft || modelLocked;
        $('psychScoringModelHelp').textContent = modelLocked
            ? 'Model dikunci karena butir sudah disusun atau dokumen sudah masuk staging. Selesaikan impor atau buat versi DRAFT baru untuk mengganti model.'
            : 'Pilih MATRIX atau MANUAL sebelum mulai menyusun butir. Nilai matriks tetap ditentukan penyusun instrumen.';
    };

    const toggleEditor = () => {
        const enabled = Boolean(state.version && state.version.status === 'DRAFT' && !state.detail?.locked_at);
        for (const id of ['psychSectionForm','psychDimensionForm','psychItemForm','psychNormForm'])
            $(id).querySelectorAll('input,select,textarea,button').forEach(node => { node.disabled = !enabled; });
        $('psychPreflight').disabled = !state.instrument || !state.version;
        $('psychPublish').disabled = !state.instrument || !state.version || state.version.status !== 'DRAFT'
            || Boolean(state.detail?.locked_at) || !state.preflightPassed;
        $('psychNewVersion').disabled = !state.instrument;
        $('psychVersion').disabled = !state.instrument;
        $('psychImportUpload').disabled = !state.version || state.version.status !== 'DRAFT' || Boolean(state.detail?.locked_at)
            || !state.scoringModelConfirmed || state.hasStagedImports;
        const canDownloadTemplate = Boolean(state.version && state.version.status === 'DRAFT' && !state.detail?.locked_at
            && state.scoringModelConfirmed
            && (state.detail?.sections || []).length > 0 && (state.detail?.dimensions || []).length > 0);
        $('psychDownloadTemplate').setAttribute('aria-disabled', canDownloadTemplate ? 'false' : 'true');
        $('psychDownloadTemplate').classList.toggle('disabled', !canDownloadTemplate);
    };

    const renderImportJob = data => {
        state.importJob = data.job || null;
        if (state.importJob?.status !== 'COMMITTED') {
            state.hasStagedImports = true;
            state.preflightPassed = false;
            if ($('psychPublish')) $('psychPublish').disabled = true;
            $('psychPreflightResult').replaceChildren();
        }
        const host = $('psychImportPreview'); host.replaceChildren();
        if (!state.importJob) return;
        const job = state.importJob;
        const summary = document.createElement('div'); summary.className = 'small mb-2';
        summary.textContent = 'Job #' + job.id + ' · ' + job.original_filename + ' · ' + job.status + ' · Valid: ' + job.valid_rows + ' · Tidak valid: ' + job.invalid_rows;
        host.append(summary);
        const table = document.createElement('div'); table.className = 'table-responsive';
        const rows = document.createElement('table'); rows.className = 'table table-sm table-bordered align-middle';
        const thead = document.createElement('thead'); const header = document.createElement('tr');
        ['Baris','Bagian','Kode Butir','Tipe','Status','Temuan','Aksi'].forEach(label => { const th=document.createElement('th'); th.textContent=label; header.append(th); });
        thead.append(header); rows.append(thead); const tbody=document.createElement('tbody');
        for (const item of data.items || []) {
            const payload=item.payload||{}; const tr=document.createElement('tr');
            [item.row_no,payload.section_key||'',payload.stable_key||'',payload.item_type||'',item.validation_status||'',(item.errors||[]).join(' ')].forEach(value=>{const td=document.createElement('td');td.textContent=String(value);tr.append(td);});
            const action=document.createElement('td');
            if(job.status!=='COMMITTED'){const button=document.createElement('button');button.type='button';button.className='btn btn-sm '+(item.excluded_at?'btn-outline-success':'btn-outline-danger');button.textContent=item.excluded_at?'Pulihkan':'Kecualikan';
                button.addEventListener('click',async()=>{try{const verb=item.excluded_at?'include':'exclude';const refreshed=await api(base+'/versions/'+requireVersion()+'/imports/'+job.id+'/items/'+item.id+'/'+verb,'POST',{});renderImportJob(refreshed);}catch(error){$('psychImportFeedback').textContent=error.message;}});action.append(button);}
            tr.append(action);tbody.append(tr);
        }
        rows.append(tbody);table.append(rows);host.append(table);
        if(job.status!=='COMMITTED'&&Number(job.valid_rows)>0&&Number(job.invalid_rows)===0){const commit=document.createElement('button');commit.type='button';commit.className='btn btn-cbt-primary btn-sm';commit.textContent='Simpan '+job.valid_rows+' Butir Valid';
            commit.addEventListener('click',async()=>{if(!window.confirm('Simpan seluruh butir valid ke versi ini?'))return;commit.disabled=true;try{const result=await api(base+'/versions/'+requireVersion()+'/imports/'+job.id+'/commit','POST',{});$('psychImportFeedback').textContent='Impor berhasil: '+result.committed_items+' butir.';const refreshed=await api(base+'/versions/'+requireVersion()+'/imports/'+job.id);renderImportJob(refreshed);await selectVersion(requireVersion());}catch(error){$('psychImportFeedback').textContent=error.message;commit.disabled=false;}});host.append(commit);}
        else if(job.status==='COMMITTED'){const done=document.createElement('span');done.className='text-success small fw-semibold';done.textContent='Import sudah di-commit.';host.append(done);}
    };
    const loadImportJobs = async versionId => {
        $('psychImportPreview').replaceChildren(); state.importJob=null; state.hasStagedImports=false; if(!versionId)return;
        const data=await api(base+'/versions/'+versionId+'/imports');
        state.hasStagedImports=(data.items||[]).some(job=>job.status!=='COMMITTED');
        if (state.hasStagedImports) state.scoringModelConfirmed = true;
        if(data.items?.length){const latest=data.items[0];renderImportJob(await api(base+'/versions/'+versionId+'/imports/'+latest.id));}
    };
    const loadKegiatan = async () => {
        const data = await api(base.replace('/psychology', '/jadwal') + '/options');
        state.kegiatan = data.psychological_kegiatan || [];
        $('psychKegiatan').replaceChildren(new Option('Pilih Kegiatan Psikologis', ''),
            ...state.kegiatan.map(item => new Option(item.nama + ' · ' + item.tahun_pelajaran + ' · ' + item.semester, item.id)));
    };

    const loadInstruments = async () => {
        state.instrument = null; state.version = null; state.detail = null;
        syncIdentityForm();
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
        syncIdentityForm();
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
        state.preflightPassed = false;
        $('psychPreflightResult').replaceChildren();
        state.version = {id: detail.id, status: detail.status, version_label: detail.version_label,
            scoring_model: String(detail.scoring_model || state.instrument?.scoring_model || 'MATRIX').toUpperCase()};
        let versionConfig = {};
        try { versionConfig = detail.config_json ? JSON.parse(detail.config_json) : {}; } catch (_) {}
        const hasAssignedItems = (detail.sections || []).some(section => (section.items || []).length > 0);
        state.scoringModelConfirmed = Boolean(versionConfig?.scoring?.model_confirmed) || hasAssignedItems;
        $('psychScoringModel').value = state.version.scoring_model;
        syncIdentityForm();
        $('psychVersionStatus').textContent = 'Status ' + detail.status + ' · ' + detail.version_label
            + (detail.locked_at ? ' · Terkunci sejak ' + detail.locked_at : '');
        renderDetail();
        toggleEditor();
        await loadImportJobs(Number(id));
        syncScoringModelControls();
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
            key.addEventListener('input', () => { options[index].option_key = key.value.trim().toUpperCase(); $('psychItemOptions').value = JSON.stringify(options); syncScoreEditor(); });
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
        if (state.version?.scoring_model === 'MANUAL') {
            host.textContent = 'Model MANUAL tidak menggunakan matriks opsi-dimensi. Gunakan skor maksimum dan alokasi dimensi yang relevan.';
            $('psychItemScoreMap').value = '[]';
            return;
        }
        const options = readOptions();
        const dimensions = state.detail?.dimensions || [];
        if (!options.length || !dimensions.length) {
            host.textContent = options.length ? 'Tambahkan dimensi pada versi untuk mengatur matriks skor.' : 'Tambahkan opsi untuk membuat matriks skor.';
            $('psychItemScoreMap').value = '[]'; return;
        }
        const mostLeast = selectedItemResponseMode() === 'MOST_LEAST';
        const requiredRoles = mostLeast ? ['MOST', 'LEAST'] : [];
        const allowedRoles = mostLeast ? ['MOST', 'LEAST', 'IGNORE'] : ['SELECT', 'REVERSE', 'IGNORE'];
        let rows = readScoreMap().filter(row =>
            options.some(option => String(option.option_key || '').trim().toUpperCase() === String(row.option_key || '').trim().toUpperCase())
            && dimensions.some(dim => Number(dim.id) === Number(row.dimension_id))
            && allowedRoles.includes(String(row.response_role || (mostLeast ? '' : 'SELECT')).toUpperCase())
        );
        for (const option of options) for (const dim of dimensions) {
            const key = String(option.option_key || '').trim().toUpperCase();
            if (mostLeast) {
                for (const role of requiredRoles) {
                    if (!rows.some(row => String(row.option_key || '').toUpperCase() === key
                        && Number(row.dimension_id) === Number(dim.id)
                        && String(row.response_role || '').toUpperCase() === role)) {
                        rows.push({option_key:key,dimension_id:Number(dim.id),points:'',response_role:role});
                    }
                }
            } else if (!rows.some(row => String(row.option_key || '').toUpperCase() === key
                && Number(row.dimension_id) === Number(dim.id))) {
                rows.push({option_key:key,dimension_id:Number(dim.id),points:'',response_role:'SELECT'});
            }
        }
        $('psychItemScoreMap').value = JSON.stringify(rows);
        options.forEach(option => {
            const group = document.createElement('div'); group.className = 'border rounded p-2';
            const heading = document.createElement('div'); heading.className = 'fw-semibold small mb-2';
            heading.textContent = 'Opsi ' + (option.option_key || '(kode belum diisi)');
            group.append(heading);
            dimensions.forEach(dim => {
                const key = String(option.option_key || '').trim().toUpperCase();
                const row = document.createElement('div'); row.className = 'row g-2 align-items-center mb-2';
                const label = document.createElement('div'); label.className = 'col-md-3 small';
                label.textContent = dim.code + ' · ' + dim.name;
                row.append(label);
                if (mostLeast) {
                    for (const roleName of requiredRoles) {
                        const score = rows.find(item => String(item.option_key || '').toUpperCase() === key
                            && Number(item.dimension_id) === Number(dim.id)
                            && String(item.response_role || '').toUpperCase() === roleName);
                        const wrap = document.createElement('div'); wrap.className = 'col-6 col-md-4';
                        const roleLabel = document.createElement('label'); roleLabel.className = 'form-label small';
                        roleLabel.textContent = roleName === 'MOST' ? 'Poin Sesuai (MOST)' : 'Poin Tidak Sesuai (LEAST)';
                        const points = document.createElement('input'); points.type = 'number'; points.step = '0.01';
                        points.className = 'form-control form-control-sm'; points.value = score?.points ?? ''; points.required = true;
                        points.setAttribute('aria-label', roleLabel.textContent + ' ' + dim.name);
                        points.addEventListener('input', () => {
                            score.points = points.value === '' ? '' : Number(points.value);
                            $('psychItemScoreMap').value = JSON.stringify(rows);
                        });
                        wrap.append(roleLabel,points); row.append(wrap);
                    }
                } else {
                    const score = rows.find(item => String(item.option_key || '').toUpperCase() === key
                        && Number(item.dimension_id) === Number(dim.id));
                    const pointsWrap = document.createElement('div'); pointsWrap.className = 'col-6 col-md-3';
                    const points = document.createElement('input'); points.type = 'number'; points.step = '0.01';
                    points.className = 'form-control form-control-sm'; points.value = score?.points ?? ''; points.required = true;
                    points.setAttribute('aria-label','Poin ' + dim.name);
                    points.addEventListener('input', () => {
                        score.points = points.value === '' ? '' : Number(points.value);
                        $('psychItemScoreMap').value = JSON.stringify(rows);
                    });
                    pointsWrap.append(points);
                    const roleWrap = document.createElement('div'); roleWrap.className = 'col-6 col-md-6';
                    const role = document.createElement('select'); role.className = 'form-select form-select-sm';
                    role.setAttribute('aria-label','Peran skor ' + dim.name);
                    [['SELECT','Dipilih'],['REVERSE','Reverse'],['IGNORE','Abaikan']].forEach(([value,labelText]) => role.add(new Option(labelText,value)));
                    role.value = score?.response_role || 'SELECT';
                    role.addEventListener('change', () => {
                        score.response_role = role.value;
                        $('psychItemScoreMap').value = JSON.stringify(rows);
                    });
                    roleWrap.append(role); row.append(pointsWrap,roleWrap);
                }
                group.append(row);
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
            ...sections.map(item => new Option(item.name + ' · ' + item.section_type, item.id)));
        const plannedCount = section => {
            let metadata = {};
            try { metadata = JSON.parse(section.metadata_json || '{}'); } catch (_) {}
            return Math.max(1, Math.min(200, Math.max(Number(metadata.planned_item_count || 5), (section.items || []).length)));
        };
        const plannedTotal = sections.reduce((sum, section) => sum + plannedCount(section), 0);
        const enteredTotal = sections.reduce((sum, section) => sum + (section.items || []).length, 0);
        const wrapper = document.createElement('div');
        const readiness = document.createElement('div');
        readiness.className = 'alert alert-light border small mb-3';
        const categoryLabels = {PERSONALITY:'Kepribadian',INTEREST:'Minat',ATTITUDE:'Sikap',MOTIVATION:'Motivasi',LEARNING_STYLE:'Gaya dan Kebiasaan Belajar'};
        const scoringLabel = state.version?.scoring_model === 'MANUAL' ? 'Manual' : 'Matriks';
        const structureReady = sections.length > 0 && dims.length > 0;
        const purpose = String(state.instrument?.notes || '').trim();
        const remainingItems = Math.max(0, plannedTotal - enteredTotal);
        readiness.textContent = (state.instrument?.nama || 'Instrumen') + ' · '
            + (categoryLabels[state.instrument?.category] || 'Kategori belum diatur') + ' · Penskoran ' + scoringLabel
            + ' · ' + sections.length + ' bagian · ' + dims.length + ' dimensi · '
            + plannedTotal + ' butir direncanakan · ' + enteredTotal + ' butir tersedia · '
            + (structureReady ? 'Struktur minimum lengkap' : 'Struktur belum lengkap')
            + (remainingItems > 0 ? ' · ' + remainingItems + ' slot butir belum diisi' : '');
        wrapper.append(readiness);
        const purposeLine = document.createElement('div');
        purposeLine.className = 'small mb-2';
        purposeLine.textContent = 'Tujuan/Kegunaan: ' + (purpose || 'Belum diisi');
        wrapper.append(purposeLine);
        const dimensionLine = document.createElement('div');
        dimensionLine.className = 'small mb-3';
        dimensionLine.textContent = 'Dimensi Pengukuran: ' + (dims.length
            ? dims.map(dimension => dimension.code + ' — ' + dimension.name).join('; ')
            : 'Belum ditambahkan');
        wrapper.append(dimensionLine);
        for (const section of sections) {
            const card = document.createElement('div');
            card.className = 'border rounded p-3 mb-2';
            const title = document.createElement('div');
            title.className = 'fw-semibold';
            title.textContent = section.sort_order + '. ' + section.name + ' · ' + section.section_type + ' · ' + section.response_mode;
            const sub = document.createElement('div');
            sub.className = 'small text-secondary';
            const instructions = String(section.instructions_html || '').replace(/<[^>]*>/g, ' ').replace(/\\s+/g, ' ').trim();
            sub.textContent = (section.items || []).length + ' dari ' + plannedCount(section) + ' butir direncanakan'
                + (instructions ? ' · Petunjuk: ' + instructions : '');
            const list = document.createElement('ol');
            list.className = 'small mb-0 mt-2';
            for (const item of section.items || []) {
                const li = document.createElement('li');
                const summary = document.createElement('div');
                summary.textContent = item.stable_key + ' · ' + item.item_type + ' · revisi #' + item.current_revision_no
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
                    feedback('Konten butir dimuat. Gunakan kode butir yang sama untuk membuat revisi.');
                });
                li.append(edit); list.append(li);
            }
            card.append(title, sub, list); wrapper.append(card);
        }
        if (!sections.length) {
            const emptySections = document.createElement('div');
            emptySections.className = 'small text-secondary mt-2';
            emptySections.textContent = 'Belum ada Bagian. Tambahkan Bagian pada tahap 2.';
            wrapper.append(emptySections);
        }
        syncItemSectionMode();
        syncDimensionMapEditor();
        const scoringConfig = detail.config_json ? JSON.parse(detail.config_json) : {};
        $('psychNormalizationFormula').value = scoringConfig?.scoring?.normalization?.formula || '';
        $('psychSaveScoringConfig').disabled = state.version?.status !== 'DRAFT' || Boolean(detail.locked_at);
        const norms = detail.norms || [];
        const normLine = document.createElement('div');
        normLine.className = 'small text-secondary mt-3 fw-semibold';
        normLine.textContent = 'Tabel norma versi (' + norms.length + ' baris) · exact population-key matching';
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
    $('psychDownloadTemplate').addEventListener('click', event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            if (!(state.detail?.sections || []).length || !(state.detail?.dimensions || []).length)
                throw new Error('Lengkapi minimal satu Bagian dan satu Dimensi sebelum mengunduh template.');
            window.location.assign(base + '/versions/' + versionId + '/template/docx');
        } catch (error) {
            feedback(error.message, true);
        }
    });

    $('psychImportForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId=requireVersion(); const file=$('psychImportFile').files?.[0];
            if(!file)throw new Error('Pilih dokumen Word terlebih dahulu.');
            if(file.size>5*1024*1024)throw new Error('Ukuran file maksimal 5 MB.');
            const form=new FormData();form.append('file',file);
            const headers={Accept:'application/json'};headers['X-CSRF-TOKEN']=document.querySelector('meta[name="csrf-token"]').content;
            $('psychImportUpload').disabled=true;
            const response=await fetch(base+'/versions/'+versionId+'/imports',{method:'POST',credentials:'same-origin',headers,body:form});
            const result=await response.json().catch(()=>null);
            if(!response.ok||result?.ok!==true)throw new Error(result?.error?.message||'Upload impor gagal.');
            renderImportJob(result.data);$('psychImportFile').value='';
            $('psychImportFeedback').textContent='Dokumen berhasil diparsing. Periksa seluruh baris sebelum commit.';
        } catch(error) {$('psychImportFeedback').textContent=error.message;}
        finally {$('psychImportUpload').disabled=!state.version||state.version.status!=='DRAFT';}
    });
    $('psychKegiatan').addEventListener('change', () => loadInstruments().catch(error => feedback(error.message, true)));
    $('psychVersion').addEventListener('change', () => selectVersion($('psychVersion').value).catch(error => feedback(error.message, true)));

    $('psychCreateForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            if (!currentKegiatanId()) throw new Error('Pilih Kegiatan Psikologis.');
            const payload = {
                nama: $('psychName').value.trim(),
                category: $('psychCategory').value,
                notes: $('psychNotes').value,
            };
            if (state.instrument) {
                const versionId = requireVersion();
                const instrumentId = Number(state.instrument.id);
                await api(base + '/versions/' + versionId + '/identity', 'PUT', payload);
                await loadInstruments();
                await selectInstrument(instrumentId);
                feedback('Identitas instrumen berhasil diperbarui.');
                return;
            }
            const data = await api(base + '/kegiatan/' + currentKegiatanId() + '/instruments', 'POST', {
                ...payload,
                scoring_model: 'MATRIX',
            });
            $('psychName').value = ''; $('psychNotes').value = '';
            await loadInstruments();
            await selectInstrument(data.instrument_id);
            feedback('Instrumen berhasil dibuat. Lengkapi bagian, dimensi, dan butir sebelum publikasi.');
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
                planned_item_count: Number($('psychSectionPlannedCount').value),
                sort_order: Number($('psychSectionOrder').value), instructions_html: $('psychSectionInstructions').value,
                is_required: true,
            });
            await selectVersion(versionId); $('psychSectionForm').reset();
            $('psychSectionOrder').value = '1'; $('psychSectionPlannedCount').value = '5';
            $('psychResponseMode').value = 'SELECT_ONE';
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
            const scoreMap = isWritten ? [] : readScoreMap();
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
                ? 'Revisi item #' + data.psych_item_revision_id + ' tersimpan; revisi sebelumnya tetap ada.'
                : 'Item #' + data.psych_item_id + ' berhasil ditambahkan.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychScoringModelForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            const model = $('psychScoringModel').value.toUpperCase();
            const result = await api(base + '/versions/' + versionId + '/scoring-config', 'PUT', {
                scoring_model: model,
            });
            await selectVersion(versionId);
            syncItemSectionMode();
            feedback('Model penskoran ' + (result.scoring_model === 'MANUAL' ? 'MANUAL' : 'MATRIX') + ' disimpan untuk versi ini.');
        } catch (error) { feedback(error.message, true); }
    });

    $('psychScoringConfigForm').addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const versionId = requireVersion();
            if (state.version?.status !== 'DRAFT' || state.detail?.locked_at) {
                throw new Error('Kebijakan penskoran hanya dapat diubah pada versi DRAFT yang belum terkunci.');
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
        state.preflightPassed = false;
        $('psychPublish').disabled = true;
        $('psychPreflightResult').replaceChildren();
        try {
            const result = await api(base + '/versions/' + requireVersion() + '/preflight');
            state.preflightPassed = Boolean(result.pass);
            $('psychPublish').disabled = !state.preflightPassed || state.version?.status !== 'DRAFT'
                || Boolean(state.detail?.locked_at);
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
            if (!state.preflightPassed) throw new Error('Jalankan Preflight dan selesaikan seluruh temuan wajib sebelum publikasi.');
            if (!window.confirm('Publikasikan versi ini? Setelah READY, struktur dan item tidak dapat diubah. Perubahan berikutnya harus melalui versi baru.')) return;
            const instrumentId = Number(state.instrument.id);
            const versionId = requireVersion();
            const result = await api(base + '/versions/' + versionId + '/publish', 'POST', {});
            await loadInstruments(); await selectInstrument(instrumentId);
            $('psychVersion').value = String(result.version_id); await selectVersion(result.version_id);
            feedback('Versi instrumen berhasil dipublikasikan.');
        } catch (error) { feedback(error.message, true); }
    });

    syncOptionEditor();
    loadKegiatan().then(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get('kegiatan_id')) $('psychKegiatan').value = params.get('kegiatan_id');
        if (currentKegiatanId()) return loadInstruments();
    }).catch(error => feedback(error.message, true));
})();
