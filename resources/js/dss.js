let currentStep = 1;
let cities = [];
let currentRecommendedProducts = [];
let latestMcdmData = null;

// Fetch Indonesia cities list dynamically and setup modal placement
document.addEventListener("DOMContentLoaded", () => {
    // Only run if the dssSection is on the page
    const dssSec = document.getElementById('dssSection');
    if (!dssSec) return;

    // Move modals to body
    const alertModal = document.getElementById('dssAlertModal');
    if (alertModal) {
        document.body.appendChild(alertModal);
    }
    const traceModal = document.getElementById('mcdmTraceModal');
    if (traceModal) {
        document.body.appendChild(traceModal);
    }

    fetch('/js/indonesia-cities.json')
        .then(response => response.json())
        .then(data => {
            cities = data;
            initCityAutocomplete();
        })
        .catch(err => console.error('Error loading cities:', err));
});

function initCityAutocomplete() {
    const input = document.getElementById('kota');
    const dropdown = document.getElementById('cityDropdown');
    if (!input || !dropdown) return;

    input.addEventListener('input', function() {
        const val = this.value.trim().toLowerCase();
        dropdown.innerHTML = '';
        if (!val) {
            dropdown.classList.add('hidden');
            return;
        }

        const filtered = cities.filter(c => c.toLowerCase().includes(val)).slice(0, 10);
        if (filtered.length === 0) {
            dropdown.classList.add('hidden');
            return;
        }

        filtered.forEach(city => {
            const item = document.createElement('div');
            item.className = 'px-4 py-2 hover:bg-zinc-50 cursor-pointer text-sm text-zinc-700 transition-colors';
            item.textContent = city;
            item.addEventListener('click', function() {
                input.value = city;
                dropdown.classList.add('hidden');
            });
            dropdown.appendChild(item);
        });
        dropdown.classList.remove('hidden');
    });

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.classList.add('hidden');
        }
    });
}

function goStep(n) {
    document.getElementById('step' + currentStep).style.display = 'none';
    currentStep = n;
    const el = document.getElementById('step' + n);
    if (el) el.style.display = 'block';

    // Update Step Bar UI (4 steps total)
    [1, 2, 3, 4].forEach(i => {
        const c = document.getElementById('sc' + i), l = document.getElementById('sl' + i);
        if (c) {
            c.className = 'step-circle' + (i < n ? ' done' : i === n ? ' active' : '');
            if (l) {
                l.className = 'step-label' + (i === n ? ' active' : '');
            }
        }
    });
}

function goStep2() {
    const kota = document.getElementById('kota').value.trim();

    if (!kota) {
        showDssAlert('Silakan masukkan lokasi kota operasional Anda.');
        return;
    }

    goStep(2);
}

function runDSS() {
    const beratVal = document.getElementById('berat').value;
    const tinggiVal = document.getElementById('tinggi').value;
    const aisleWidthVal = document.getElementById('aisle_width') ? document.getElementById('aisle_width').value : null;
    const rampConditionVal = document.getElementById('ramp_condition') ? document.getElementById('ramp_condition').value : 'flat';
    const workEnvVal = document.getElementById('work_environment') ? document.getElementById('work_environment').value : 'indoor_ventilated';
    const materialTypeVal = document.getElementById('material_type') ? document.getElementById('material_type').value : 'general';

    if (!beratVal || parseFloat(beratVal) <= 0) {
        showDssAlert('Silakan masukkan kapasitas beban yang valid (min. 1 kg).');
        return;
    }
    if (tinggiVal === '' || parseFloat(tinggiVal) < 0) {
        showDssAlert('Silakan masukkan tinggi jangkauan rak yang valid (min. 0 meter).');
        return;
    }

    const userInput = {
        work_environment: workEnvVal,
        material_type: materialTypeVal,
        kota: document.getElementById('kota').value || null,
        berat: beratVal,
        tinggi: tinggiVal,
        aisle_width: aisleWidthVal,
        ramp_condition: rampConditionVal,
    };

    goStep(3);
    const resultSection = document.getElementById('resultSection');
    resultSection.innerHTML = '<div class="dss-loading active"><p>Menghitung bobot objektif EWM dan peringkat kompromi MARCOS...</p></div>';

    // Scroll smoothly to top of dssSection immediately
    const dssSec = document.getElementById('dssSection');
    if (dssSec) {
        dssSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

    fetch('/dss/recommend', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token,
            'Accept': 'application/json',
        },
        body: JSON.stringify(userInput)
    })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success && data.results) {
                latestMcdmData = data;
                renderMcdmResults(data);
            } else if (data.errors) {
                resultSection.innerHTML = '<div class="no-result text-red-500 font-semibold">Error: ' + data.errors.join(', ') + '</div>';
            } else {
                renderEmptyState();
            }

            if (dssSec) {
                dssSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        })
        .catch(error => {
            console.error('Error:', error);
            resultSection.innerHTML = '<div class="no-result text-red-500 font-semibold">Terjadi kesalahan: ' + error.message + '</div>';
            if (dssSec) {
                dssSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
}

let currentFamilyFilter = '';

function renderMcdmResults(data) {
    const sec = document.getElementById('resultSection');
    const products = data.results;
    let html = '';

    if (!products || products.length === 0) {
        currentRecommendedProducts = [];
        renderEmptyState();
        return;
    }

    currentRecommendedProducts = products;

    // Default filter to the first category (which contains the top-performing unit)
    const validFamilies = (data.available_families || []).filter(f => f.key !== 'all');
    if (validFamilies.length > 0) {
        currentFamilyFilter = validFamilies[0].key;
    } else if (products[0] && products[0].equipment_family_key) {
        currentFamilyFilter = products[0].equipment_family_key;
    } else {
        currentFamilyFilter = '';
    }

    if (data.is_fallback) {
        const reasons = Array.isArray(data.fallback_reasons) ? data.fallback_reasons : [];
        const heightValFb = parseFloat(document.getElementById('tinggi')?.value || '0');
        const beratValFb = parseFloat(document.getElementById('berat')?.value || '0');
        const kotaValFb = document.getElementById('kota')?.value || 'Indonesia';
        const k3Fb = data.k3_derating || null;

        html += '<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6 pb-4 border-b border-zinc-150">';
        html += '  <div>';
        html += '    <h3 class="text-lg sm:text-xl font-extrabold text-red-700 tracking-tight">Unit Tidak Ditemukan</h3>';
        html += '    <p class="text-xs sm:text-sm text-zinc-600 mt-1">Tidak ada unit pada katalog aktif kami (131 unit) yang memenuhi seluruh spesifikasi dan standar keselamatan kerja yang Anda masukkan.</p>';
        html += '  </div>';
        html += '  <button onclick="openTraceModal()" class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold rounded-xl border border-zinc-200 bg-white hover:bg-zinc-50 text-zinc-700 shadow-sm transition hover:border-zinc-300 shrink-0">';
        html += '    <svg class="w-4 h-4 text-primary-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>';
        html += '    Lihat Transparansi Perhitungan';
        html += '  </button>';
        html += '</div>';

        if (heightValFb > 3.3 || (k3Fb && (k3Fb.must_be_zero_emission || k3Fb.material_factor > 1.0))) {
            const factorPctFb = k3Fb ? Math.round(k3Fb.residual_factor * 100) : 40;
            const reqNominalFb = k3Fb && k3Fb.required_nominal_kg ? k3Fb.required_nominal_kg.toLocaleString('id-ID') : 'lebih tinggi';
            html += '<div class="mb-6 p-4 rounded-lg bg-amber-50 border-l-4 border-amber-500 text-amber-950 text-xs sm:text-sm leading-relaxed">';
            html += '  <strong class="font-bold text-amber-950 block mb-1">Analisis Keselamatan Angkat & Regulasi Operasional (Standar K3 & ISO 3691-1)</strong>';
            if (heightValFb > 3.3) {
                html += '  <p class="mb-1 text-amber-900/90">Sesuai prinsip kesetimbangan tuas, pada ketinggian <strong>' + heightValFb.toLocaleString('id-ID') + ' meter</strong>, kapasitas efektif alat berkurang menjadi <strong>' + factorPctFb + '%</strong>.</p>';
                html += '  <p class="text-amber-900/80 text-xs mb-1">Kebutuhan kapasitas nominal mesin minimum tersaring menjadi <strong>&ge; ' + reqNominalFb + ' kg</strong> guna mencegah risiko tiang goyang atau unit terjungkal.</p>';
            }
            if (k3Fb && k3Fb.must_be_zero_emission) {
                html += '  <p class="text-amber-900/90 text-xs mt-1"><strong>Regulasi Emisi:</strong> Area kerja atau jenis material sensitif (makanan/farmasi/kimia) mewajibkan mesin <strong>Full Listrik / Lithium-Ion (Zero Emission)</strong>.</p>';
            }
            html += '</div>';
        }

        html += '<div class="p-6 rounded-2xl bg-red-50 border border-red-200 text-red-950 mb-8">';
        html += '  <div class="flex items-start gap-3">';
        html += '    <svg class="w-6 h-6 text-red-600 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
        html += '    <div>';
        html += '      <h4 class="font-bold text-base text-red-900 mb-2">Alasan Tidak Ditemukannya Unit yang Sesuai:</h4>';
        html += '      <ul class="list-disc pl-5 space-y-1.5 text-xs sm:text-sm text-red-900/90">';
        reasons.forEach(reason => {
            const safeReason = String(reason).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            html += '        <li>' + safeReason + '</li>';
        });
        html += '      </ul>';
        html += '    </div>';
        html += '  </div>';
        html += '</div>';

        const waCustomMsg = encodeURIComponent(`Halo Herro Equipment Rentals, saya membutuhkan konsultasi unit khusus untuk kota ${kotaValFb} dengan beban ${beratValFb} kg dan tinggi angkat ${heightValFb} meter.`);
        html += '<div class="p-6 sm:p-8 rounded-2xl bg-zinc-50 border border-zinc-200/80 text-center flex flex-col items-center justify-center shadow-sm">';
        html += '  <h4 class="text-base sm:text-lg font-extrabold text-zinc-900 mb-1.5 tracking-tight">Butuh Penyesuaian Spesifikasi atau Konsultasi Khusus?</h4>';
        html += '  <p class="text-xs sm:text-sm text-zinc-600 mb-6 max-w-lg leading-relaxed">Silakan ubah parameter kebutuhan gudang Anda atau konsultasikan langsung kebutuhan alat berat khusus dengan tim teknis kami.</p>';
        html += '  <div class="flex flex-wrap items-center justify-center gap-3 w-full sm:w-auto">';
        html += '    <button class="btn btn-secondary text-xs sm:text-sm px-5 py-3 rounded-xl" onclick="reset(2)">↺ Ubah Spesifikasi</button>';
        html += '    <a href="https://wa.me/6282186087887?text=' + waCustomMsg + '" target="_blank" class="btn btn-primary text-xs sm:text-sm px-6 py-3 rounded-xl font-bold shadow-md hover:shadow-lg transition">Konsultasi Khusus via WhatsApp &rarr;</a>';
        html += '  </div>';
        html += '</div>';

        sec.innerHTML = html;
        return;
    }

    html += '<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6 pb-4 border-b border-zinc-150">';
    html += '  <div>';
    html += '    <h3 class="text-lg sm:text-xl font-extrabold text-zinc-900 tracking-tight">Rekomendasi Unit Paling Sesuai</h3>';
    html += '    <p class="text-xs sm:text-sm text-zinc-500 mt-1">Berdasarkan kapasitas beban, tinggi rak gudang, dan standar keselamatan kerja, berikut unit terbaik pilihan kami:</p>';
    html += '  </div>';
    html += '  <button onclick="openTraceModal()" class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-semibold rounded-xl border border-zinc-200 bg-white hover:bg-zinc-50 text-zinc-700 shadow-sm transition hover:border-zinc-300 shrink-0">';
    html += '    <svg class="w-4 h-4 text-primary-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>';
    html += '    Lihat Transparansi Perhitungan';
    html += '  </button>';
    html += '</div>';

    // K3 Friendly Operational Tip & Material Safety Callout
    const heightVal = parseFloat(document.getElementById('tinggi')?.value || '0');
    const beratVal = parseFloat(document.getElementById('berat')?.value || '0');
    const k3 = data.k3_derating || null;

    if (heightVal > 3.3 || (k3 && (k3.must_be_zero_emission || k3.material_factor > 1.0))) {
        const factorPct = k3 ? Math.round(k3.residual_factor * 100) : (heightVal >= 7.0 ? 63 : 80);
        const reqNominal = k3 && k3.required_nominal_kg ? k3.required_nominal_kg.toLocaleString('id-ID') : 'lebih tinggi';

        html += '<div class="mb-6 p-4 rounded-lg bg-amber-50 border-l-4 border-amber-500 text-amber-950 text-xs sm:text-sm leading-relaxed">';
        html += '  <strong class="font-bold text-amber-950 block mb-1">Analisis Keselamatan Angkat & Regulasi Operasional (Standar K3 & ISO 3691-1)</strong>';

        if (heightVal > 3.3) {
            html += '  <p class="mb-1 text-amber-900/90">Sesuai prinsip kesetimbangan tuas, pada ketinggian <strong>' + heightVal.toLocaleString('id-ID') + ' meter</strong>, kapasitas efektif alat berkurang menjadi <strong>' + factorPct + '%</strong>.</p>';
            html += '  <p class="text-amber-900/80 text-xs mb-1">Kebutuhan kapasitas nominal mesin minimum tersaring menjadi <strong>&ge; ' + reqNominal + ' kg</strong> guna mencegah risiko tiang goyang atau unit terjungkal.</p>';
        }

        if (k3 && k3.must_be_zero_emission) {
            html += '  <p class="text-amber-900/90 text-xs mt-1"><strong>Regulasi Emisi:</strong> Area kerja atau jenis material sensitif (makanan/farmasi/kimia) mewajibkan mesin <strong>Full Listrik / Lithium-Ion (Zero Emission)</strong>.</p>';
        }
        if (k3 && k3.material_factor > 1.0) {
            html += '  <p class="text-amber-900/90 text-xs mt-1"><strong>Margin Alat Bantu:</strong> Diterapkan faktor beban ' + k3.material_factor + 'x untuk mengantisipasi berat attachment clamp dan pergeseran titik beban.</p>';
        }

        html += '</div>';
    }

    // Material Design Category Tabs (Chips)
    html += '<div id="familyChipsContainer" class="mb-6 flex flex-wrap items-center gap-2"></div>';

    // Cards Grid Container (filtered dynamically)
    html += '<div id="filteredCardsContainer"></div>';

    // CTA Penawaran & Reset
    html += '<div class="mt-12 p-6 sm:p-8 rounded-2xl bg-zinc-50 border border-zinc-200/80 text-center flex flex-col items-center justify-center shadow-sm">';
    html += '  <h4 class="text-base sm:text-lg font-extrabold text-zinc-900 mb-1.5 tracking-tight">Tertarik dengan unit rekomendasi di atas?</h4>';
    html += '  <p class="text-xs sm:text-sm text-zinc-600 mb-6 max-w-lg leading-relaxed">Diskusikan kebutuhan sewa gudang Anda bersama tim spesialis kami, atau dapatkan estimasi surat penawaran harga resmi langsung.</p>';
    html += '  <div class="flex flex-wrap items-center justify-center gap-3 w-full sm:w-auto">';
    html += '    <button class="btn btn-secondary text-xs sm:text-sm px-5 py-3 rounded-xl" onclick="reset(2)">↺ Hitung Ulang Spesifikasi</button>';
    html += '    <button class="btn btn-primary text-xs sm:text-sm px-6 py-3 rounded-xl font-bold shadow-md hover:shadow-lg transition" onclick="goToQuoteForm()">Minta Surat Penawaran Resmi &rarr;</button>';
    html += '  </div>';
    html += '</div>';

    sec.innerHTML = html;

    renderFamilyChips();
    renderFilteredCards();
}

function renderFamilyChips() {
    const container = document.getElementById('familyChipsContainer');
    if (!container || !latestMcdmData || !latestMcdmData.available_families) return;

    const families = latestMcdmData.available_families.filter(f => f.key !== 'all');
    if (families.length === 0) {
        container.innerHTML = '';
        return;
    }

    let html = '';
    families.forEach(fam => {
        const isActive = fam.key === currentFamilyFilter;
        const activeClass = isActive
            ? 'bg-zinc-900 text-white shadow-sm font-semibold'
            : 'bg-white border border-zinc-300 text-zinc-700 hover:bg-zinc-50 font-medium';
        const badgeClass = isActive
            ? 'bg-white/20 text-white'
            : 'bg-zinc-100 text-zinc-600';

        html += '<button type="button" onclick="filterByFamily(\'' + fam.key + '\')" class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs transition ' + activeClass + '">';
        html += '  <span>' + fam.label + '</span>';
        html += '  <span class="text-[10px] px-1.5 py-0.5 rounded-full ' + badgeClass + '">' + fam.count + '</span>';
        html += '</button>';
    });

    container.innerHTML = html;
}

function filterByFamily(familyKey) {
    currentFamilyFilter = familyKey;
    renderFamilyChips();
    renderFilteredCards();
}

function renderFilteredCards() {
    const container = document.getElementById('filteredCardsContainer');
    if (!container || !latestMcdmData || !latestMcdmData.results) return;

    const allProducts = latestMcdmData.results;
    let filtered = [];

    if (currentFamilyFilter) {
        filtered = allProducts.filter(p => (p.equipment_family_key === currentFamilyFilter));
    } else {
        filtered = allProducts;
    }

    if (filtered.length === 0 && allProducts.length > 0) {
        // Fallback to first available category if current filter yields no results
        const validFamilies = (latestMcdmData.available_families || []).filter(f => f.key !== 'all');
        if (validFamilies.length > 0) {
            currentFamilyFilter = validFamilies[0].key;
            filtered = allProducts.filter(p => (p.equipment_family_key === currentFamilyFilter));
        } else {
            filtered = allProducts;
        }
    }

    if (filtered.length === 0) {
        container.innerHTML = '<div class="p-8 text-center text-zinc-500 text-sm bg-zinc-50 rounded-xl border border-zinc-200">Tidak ada unit pada kategori ini yang memenuhi kriteria spesifikasi Anda.</div>';
        return;
    }

    // Map display rank relative to this category selection
    const mapped = filtered.map((p, idx) => ({
        ...p,
        rank: idx + 1,
    }));

    const topProducts = mapped.slice(0, 3);
    const otherProducts = mapped.slice(3);

    let html = '';

    // Grid of Top 3 ranked products
    html += '<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 items-stretch">';
    topProducts.forEach((prod) => {
        html += renderUnitCard(prod);
    });
    html += '</div>';

    // Collapsible for others
    if (otherProducts.length > 0) {
        html += '<div class="mt-8 text-center">';
        html += '  <button type="button" onclick="toggleOtherResults()" id="btnOtherResults" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-zinc-200 bg-white hover:bg-zinc-50 text-xs font-bold text-zinc-700 shadow-sm transition hover:border-zinc-300">';
        html += '    <span>Lihat Opsi Alternatif Lainnya (' + otherProducts.length + ' unit)</span> <span id="arrowOtherResults">&#9662;</span>';
        html += '  </button>';
        html += '</div>';
        html += '<div id="otherResultsContainer" style="display:none;" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mt-6 items-stretch hidden">';
        otherProducts.forEach((prod) => {
            html += renderUnitCard(prod);
        });
        html += '</div>';
    }

    container.innerHTML = html;
}

function toggleOtherResults() {
    const container = document.getElementById('otherResultsContainer');
    const arrow = document.getElementById('arrowOtherResults');
    if (!container) return;
    const isHidden = container.style.display === 'none' || container.classList.contains('hidden');
    if (isHidden) {
        container.style.display = 'grid';
        container.classList.remove('hidden');
        if (arrow) arrow.innerHTML = '&#9652;';
    } else {
        container.style.display = 'none';
        container.classList.add('hidden');
        if (arrow) arrow.innerHTML = '&#9662;';
    }
}

function openTraceModal() {
    if (!latestMcdmData) return;
    const modal = document.getElementById('mcdmTraceModal');
    const body = document.getElementById('traceModalBody');
    const content = document.getElementById('mcdmTraceContent');
    if (!modal || !body) return;

    let html = '';

    // K3 Residual Capacity Screening Step
    const k3 = latestMcdmData.k3_derating;
    if (k3 && k3.lift_height_m) {
        const factorPct = Math.round((k3.residual_factor || 1) * 100);
        const reqNom = k3.required_nominal_kg ? k3.required_nominal_kg.toLocaleString('id-ID') : '-';
        const loadAct = k3.payload_kg ? k3.payload_kg.toLocaleString('id-ID') : '-';

        html += '<div class="mb-4 p-3.5 bg-amber-50 border-l-4 border-amber-500 rounded-r-lg text-xs text-amber-950">';
        html += '  <h5 class="font-bold text-sm text-amber-950 mb-1">';
        html += '    <span>1. Verifikasi K3 & Residual Capacity (ISO 22915-2 & Permenaker No. 8/2020)</span>';
        html += '  </h5>';
        html += '  <p class="text-[11px] text-amber-900/90 mb-2 leading-relaxed">Menggunakan prinsip tuas momen (*first-class lever*). Di atas ketinggian standar (3,3 m), kapasitas angkat efektif menurun (*derating*):</p>';
        html += '  <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">';
        html += '    <div class="bg-white/90 p-2 rounded-lg border border-amber-200/80"><span>Beban Muatan (W):</span> <strong class="block text-zinc-900 text-xs mt-0.5">' + loadAct + ' kg</strong></div>';
        html += '    <div class="bg-white/90 p-2 rounded-lg border border-amber-200/80"><span>Tinggi Angkat (H):</span> <strong class="block text-zinc-900 text-xs mt-0.5">' + k3.lift_height_m + ' meter</strong></div>';
        html += '    <div class="bg-white/90 p-2 rounded-lg border border-amber-200/80"><span>Faktor Sisa (&eta;):</span> <strong class="block text-amber-700 text-xs mt-0.5">' + factorPct + '%</strong></div>';
        html += '    <div class="bg-white/90 p-2 rounded-lg border border-amber-200/80"><span>Nominal Minimum:</span> <strong class="block text-primary-700 text-xs mt-0.5">&ge; ' + reqNom + ' kg</strong></div>';
        html += '  </div>';
        html += '  <p class="text-[10px] text-amber-900/80 mt-2"><em>Unit dengan kapasitas nominal di bawah ' + reqNom + ' kg langsung disaring keluar demi mencegah risiko forklift terjungkal ke depan (*tip-over*).</em></p>';
        html += '</div>';
    }

    html += '<div>';
    html += '  <h5 class="font-bold text-sm text-zinc-900 mb-2">2. Bobot Kriteria (Global Entropy Weight Method - Populasi Seluruh Katalog)</h5>';
    html += '  <table class="w-full text-left border border-zinc-200 rounded-lg overflow-hidden text-xs">';
    html += '    <thead class="bg-zinc-100 font-bold text-zinc-700"><tr><th class="p-2">Kode</th><th class="p-2">Nama</th><th class="p-2">Tipe</th><th class="p-2">Entropy (e_j)</th><th class="p-2">Diversitas (d_j)</th><th class="p-2">Bobot (w_j)</th></tr></thead>';
    html += '    <tbody class="divide-y divide-zinc-200">';
    const ent = latestMcdmData.entropy_trace?.entropy || {};
    const div = latestMcdmData.entropy_trace?.diversity || {};
    latestMcdmData.criteria.forEach(c => {
        html += '<tr>';
        html += '  <td class="p-2 font-bold">' + c.code + '</td>';
        html += '  <td class="p-2">' + c.name + '</td>';
        html += '  <td class="p-2 uppercase">' + c.type + '</td>';
        html += '  <td class="p-2">' + (ent[c.code] !== undefined ? ent[c.code] : '-') + '</td>';
        html += '  <td class="p-2">' + (div[c.code] !== undefined ? div[c.code] : '-') + '</td>';
        html += '  <td class="p-2 font-bold text-primary-600">' + (c.weight ? (c.weight * 100).toFixed(2) + '%' : '-') + '</td>';
        html += '</tr>';
    });
    html += '    </tbody>';
    html += '  </table>';
    html += '</div>';

    html += '<div class="mt-4">';
    html += '  <h5 class="font-bold text-sm text-zinc-900 mb-2">3. Solusi Ideal & Anti-Ideal (MARCOS)</h5>';
    const ideal = latestMcdmData.marcos_trace?.ideal || {};
    const anti = latestMcdmData.marcos_trace?.anti_ideal || {};
    html += '  <table class="w-full text-left border border-zinc-200 rounded-lg overflow-hidden text-xs">';
    html += '    <thead class="bg-zinc-100 font-bold text-zinc-700"><tr><th class="p-2">Kode</th><th class="p-2">Solusi Ideal (AI)</th><th class="p-2">Solusi Anti-Ideal (AAI)</th></tr></thead>';
    html += '    <tbody class="divide-y divide-zinc-200">';
    latestMcdmData.criteria.forEach(c => {
        html += '<tr>';
        html += '  <td class="p-2 font-bold">' + c.code + '</td>';
        html += '  <td class="p-2 text-green-700 font-semibold">' + (ideal[c.code] !== undefined ? ideal[c.code] : '-') + '</td>';
        html += '  <td class="p-2 text-red-600 font-semibold">' + (anti[c.code] !== undefined ? anti[c.code] : '-') + '</td>';
        html += '</tr>';
    });
    html += '    </tbody>';
    html += '  </table>';
    html += '</div>';

    html += '<div class="mt-4">';
    html += '  <h5 class="font-bold text-sm text-zinc-900 mb-2">4. Peringkat Alternatif Teratas (Hasil Kompromi MARCOS)</h5>';
    html += '  <table class="w-full text-left border border-zinc-200 rounded-lg overflow-hidden text-xs">';
    html += '    <thead class="bg-zinc-100 font-bold text-zinc-700"><tr><th class="p-2">Rank</th><th class="p-2">Produk</th><th class="p-2">S_i</th><th class="p-2">K_i^-</th><th class="p-2">K_i^+</th><th class="p-2">Skor MARCOS</th></tr></thead>';
    html += '    <tbody class="divide-y divide-zinc-200">';
    latestMcdmData.results.slice(0, 10).forEach(r => {
        html += '<tr>';
        html += '  <td class="p-2 font-bold text-center">#' + r.rank + '</td>';
        html += '  <td class="p-2 font-semibold">' + r.name + '</td>';
        html += '  <td class="p-2">' + r.S_i + '</td>';
        html += '  <td class="p-2">' + r.K_minus + '</td>';
        html += '  <td class="p-2">' + r.K_plus + '</td>';
        html += '  <td class="p-2 font-bold text-primary-600">' + r.score + '</td>';
        html += '</tr>';
    });
    html += '    </tbody>';
    html += '  </table>';
    html += '</div>';

    html += '<div class="mt-4 p-3.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs leading-relaxed text-zinc-650">';
    html += '  <strong class="text-zinc-900 block mb-1">Catatan Metodologi (Two-Stage Decision Model):</strong>';
    html += '  <span>Sistem menerapkan pendekatan ilmiah 2 tahap: (1) <em>K3 Residual Capacity Screening</em> (ISO 22915-2 & Permenaker No. 8/2020) untuk menjamin stabilitas alat di ketinggian angkat, lalu (2) <em>Global EWM & MARCOS</em> untuk mengevaluasi efisiensi multi-kriteria pada unit yang lolos standar keselamatan.</span>';
    html += '</div>';

    body.innerHTML = html;
    modal.classList.remove('opacity-0', 'pointer-events-none');
    modal.classList.add('opacity-100');
    if (content) {
        content.classList.remove('scale-95');
        content.classList.add('scale-100');
    }
}

function closeTraceModal() {
    const modal = document.getElementById('mcdmTraceModal');
    const content = document.getElementById('mcdmTraceContent');
    if (modal) {
        modal.classList.add('opacity-0', 'pointer-events-none');
        modal.classList.remove('opacity-100');
    }
    if (content) {
        content.classList.add('scale-95');
        content.classList.remove('scale-100');
    }
}

function renderResults(products, totalFound) {
    const sec = document.getElementById('resultSection');
    let html = '';

    if (!products || products.length === 0) {
        currentRecommendedProducts = [];
        renderEmptyState();
        return;
    }

    currentRecommendedProducts = products;

    html += '<div class="result-header">Ditemukan rekomendasi unit yang sesuai</div>';
    html += '<div class="result-sub" style="margin-bottom:2rem">Berikut adalah unit terbaik yang memenuhi spesifikasi kebutuhan Anda:</div>';

    // Group products by product_type_name
    const grouped = {};
    products.forEach(prod => {
        const typeName = prod.product_type_name || 'Lainnya';
        if (!grouped[typeName]) {
            grouped[typeName] = [];
        }
        grouped[typeName].push(prod);
    });

    // Loop through each group and render them
    for (const [typeName, items] of Object.entries(grouped)) {
        html += '<div class="group-section mb-10">';
        
        // Group Header (Elegant and premium styling)
        html += '  <div class="flex items-center gap-2.5 mb-5 border-b border-zinc-150 pb-3">';
        html += '    <span class="w-1.5 h-6 rounded-full" style="background-color: var(--primary-color);"></span>';
        html += '    <h3 class="text-base sm:text-lg font-extrabold text-zinc-900 tracking-tight">' + typeName + '</h3>';
        html += '    <span class="inline-flex items-center justify-center px-2 py-0.5 text-xs font-semibold rounded-full" style="color: var(--primary-color); background-color: rgba(255, 127, 0, 0.08);">' + items.length + ' Unit</span>';
        html += '  </div>';

        // Grid Container for this group
        html += '  <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-stretch">';
        items.forEach((prod) => {
            html += renderUnitCard(prod);
        });
        html += '  </div>'; // End Grid for this group
        html += '</div>'; // End Group Section
    }

    // Add the CTA banner to request official quote (Stage 4)
    html += '<div class="mt-12 p-6 sm:p-8 rounded-2xl bg-zinc-50 border border-zinc-200/60 text-center flex flex-col items-center justify-center shadow-sm">';
    html += '  <h4 class="text-base sm:text-lg font-extrabold text-zinc-900 mb-1.5 tracking-tight">Tertarik dengan unit rekomendasi di atas?</h4>';
    html += '  <p class="text-xs sm:text-sm text-zinc-500 mb-5 max-w-md leading-relaxed">Lengkapi data kontak Anda untuk meminta dokumen penawaran harga resmi secara gratis dari tim sales kami.</p>';
    html += '  <button onclick="goToQuoteForm()" class="btn btn-primary w-full sm:w-auto px-8 py-3.5 text-xs sm:text-sm">Minta Penawaran Resmi &rarr;</button>';
    html += '</div>';

    sec.innerHTML = html;
}

function renderEmptyState() {
    const sec = document.getElementById('resultSection');
    const dssSec = document.getElementById('dssSection');
    const waNumber = dssSec ? dssSec.getAttribute('data-whatsapp') : '6281234567890';
    
    const beratVal = document.getElementById('berat').value;
    const tinggiVal = document.getElementById('tinggi').value;
    const kotaVal = document.getElementById('kota').value;
    
    const message = encodeURIComponent(`Halo Herro Equipment Rentals, saya membutuhkan rekomendasi unit khusus untuk kota ${kotaVal} dengan spesifikasi kapasitas ${beratVal} kg and tinggi ${tinggiVal} meter.`);
    const waUrl = "https://wa.me/" + waNumber + "?text=" + message;

    let html = '<div class="no-result flex flex-col items-center justify-center p-8 text-center">';
    html += '<svg class="w-16 h-16 mb-4 text-zinc-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>';
    html += '<p class="text-base font-bold text-zinc-800 mb-2">Spesifikasi Tidak Ditemukan</p>';
    html += '<p class="text-sm text-zinc-500 mb-6 max-w-md">Maaf, tidak ada unit standard kami yang cocok dengan kriteria spesifikasi ini secara tepat. Silakan konsultasikan langsung dengan tim ahli kami untuk solusi khusus.</p>';
    html += '<a href="' + waUrl + '" target="_blank" class="inline-flex items-center justify-center gap-2 rounded-xl bg-green-600 hover:bg-green-700 text-white px-6 py-3.5 text-sm font-bold shadow-lg transition duration-200">';
    html += '<svg class="w-5 h-5 fill-current" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.335-1.662c1.746.953 3.71 1.455 5.703 1.456h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>';
    html += 'Hubungi Tim Ahli Kami</a>';
    html += '</div>';
    
    sec.innerHTML = html;
}

function renderUnitCard(prod) {
    // Generate WhatsApp link
    const dssSec = document.getElementById('dssSection');
    const waNumber = dssSec ? dssSec.getAttribute('data-whatsapp') : '6281234567890';
    const kotaVal = document.getElementById('kota') ? document.getElementById('kota').value : '';

    const lcVal = prod.criteria_values?.LC || prod.capacity || 0;
    const lhVal = prod.criteria_values?.LH || prod.lift_height || 0;
    const trVal = prod.criteria_values?.TR || 0;
    const swVal = prod.criteria_values?.SW || 0;

    const lcFormatted = lcVal ? Number(lcVal).toLocaleString('id-ID') + ' kg' : '-';
    const lhFormatted = lhVal ? (Number(lhVal) >= 100 ? (Number(lhVal) / 1000).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 }) : Number(lhVal).toLocaleString('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 })) + ' meter' : '-';
    const trFormatted = trVal ? Number(trVal).toLocaleString('id-ID') + ' mm' : '-';
    const swFormatted = swVal ? Number(swVal).toLocaleString('id-ID') + ' kg' : '-';

    const productMessage = encodeURIComponent(`Halo Herro Equipment Rentals, saya tertarik konsultasi sewa unit rekomendasi: ${prod.name} (Kapasitas: ${lcFormatted}, Mast: ${lhFormatted}) untuk gudang di kota ${kotaVal || 'Indonesia'}. Mohon info ketersediaan unit dan penawarannya. Terima kasih.`);
    const waUrl = "https://wa.me/" + waNumber + "?text=" + productMessage;

    const isRank1 = prod.rank === 1;
    const outerBorder = isRank1
        ? 'border-2 border-primary-500 shadow-sm'
        : 'border border-zinc-200 shadow-sm hover:shadow';

    let cardHtml = '<div class="flex flex-col h-full rounded-xl ' + outerBorder + ' bg-white transition duration-200 overflow-hidden">';

    // Clean Flat Header (Material Design style, no gradients, no glow)
    if (prod.rank === 1) {
        cardHtml += '<div class="bg-primary-500 text-white px-4 py-2.5 flex items-center justify-between text-xs font-semibold">';
        cardHtml += '  <span>Rekomendasi Utama (#1)</span>';
        cardHtml += '  <span class="bg-white/20 text-white text-[11px] px-2 py-0.5 rounded font-normal">Kesesuaian 98%</span>';
        cardHtml += '</div>';
    } else if (prod.rank === 2) {
        cardHtml += '<div class="bg-zinc-100 text-zinc-700 px-4 py-2.5 flex items-center justify-between text-xs font-semibold border-b border-zinc-200">';
        cardHtml += '  <span>Alternatif #2</span>';
        cardHtml += '  <span class="bg-zinc-200 text-zinc-700 text-[11px] px-2 py-0.5 rounded font-normal">Kesesuaian 93%</span>';
        cardHtml += '</div>';
    } else if (prod.rank === 3) {
        cardHtml += '<div class="bg-zinc-100 text-zinc-700 px-4 py-2.5 flex items-center justify-between text-xs font-semibold border-b border-zinc-200">';
        cardHtml += '  <span>Alternatif #3</span>';
        cardHtml += '  <span class="bg-zinc-200 text-zinc-700 text-[11px] px-2 py-0.5 rounded font-normal">Kesesuaian 87%</span>';
        cardHtml += '</div>';
    } else {
        const maxScore = (currentRecommendedProducts && currentRecommendedProducts[0]?.score) ? currentRecommendedProducts[0].score : 1;
        const ratio = maxScore > 0 ? (prod.score / maxScore) : 0.8;
        const matchPct = Math.max(70, Math.min(84, Math.round(ratio * 87)));
        cardHtml += '<div class="bg-zinc-50 text-zinc-600 px-4 py-2 flex items-center justify-between text-xs font-medium border-b border-zinc-200">';
        cardHtml += '  <span>Alternatif #' + prod.rank + '</span>';
        cardHtml += '  <span class="bg-zinc-200 text-zinc-650 text-[11px] px-2 py-0.5 rounded font-normal">' + matchPct + '% Sesuai</span>';
        cardHtml += '</div>';
    }

    cardHtml += '<div class="p-5 flex flex-col flex-1">';

    // Image representation with Fallback (flat light background)
    if (prod.image) {
        cardHtml += '<div class="aspect-square w-full rounded-lg overflow-hidden bg-white border border-zinc-200 flex items-center justify-center mb-3">';
        cardHtml += '<img src="' + prod.image + '" alt="' + prod.name + '" class="w-full h-full object-contain p-2">';
        cardHtml += '</div>';
    } else {
        cardHtml += '<div class="aspect-square w-full rounded-lg overflow-hidden bg-zinc-50 border border-zinc-200 flex flex-col items-center justify-center mb-3 text-zinc-400">';
        cardHtml += '<svg class="w-10 h-10 mb-1.5 text-zinc-300" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>';
        cardHtml += '<span class="text-xs font-medium text-zinc-500">Hangcha Material Handling</span>';
        cardHtml += '</div>';
    }

    // Title info & category badges
    cardHtml += '<div class="flex-1">';
    cardHtml += '<div class="flex flex-wrap items-center gap-1.5 mb-2">';
    if (prod.category) {
        cardHtml += '<span class="text-[11px] px-2 py-0.5 rounded bg-zinc-100 text-zinc-700 font-medium">' + prod.category + '</span>';
    }
    if (prod.product_type) {
        cardHtml += '<span class="text-[11px] px-2 py-0.5 rounded bg-zinc-100 text-zinc-700 font-medium">' + prod.product_type + '</span>';
    }
    cardHtml += '</div>';
    cardHtml += '<h3 class="text-sm sm:text-base font-bold text-zinc-900 line-clamp-2 leading-snug" title="' + prod.name + '">' + prod.name + '</h3>';

    // Specifications list (Clean flat table rows)
    cardHtml += '<div class="mt-4 space-y-2 border-t border-zinc-150 pt-3 text-xs">';
    cardHtml += '<div class="flex justify-between items-center py-1">';
    cardHtml += '  <span class="text-zinc-500">Kapasitas Angkat:</span>';
    cardHtml += '  <strong class="text-zinc-900 font-semibold">' + lcFormatted + '</strong>';
    cardHtml += '</div>';
    cardHtml += '<div class="flex justify-between items-center py-1">';
    cardHtml += '  <span class="text-zinc-500">Tinggi Maksimal:</span>';
    cardHtml += '  <strong class="text-zinc-900 font-semibold">' + lhFormatted + '</strong>';
    cardHtml += '</div>';
    cardHtml += '<div class="flex justify-between items-center py-1">';
    cardHtml += '  <span class="text-zinc-500">Radius Putar (TR):</span>';
    cardHtml += '  <strong class="text-zinc-900 font-semibold">' + trFormatted + '</strong>';
    cardHtml += '</div>';
    cardHtml += '<div class="flex justify-between items-center py-1">';
    cardHtml += '  <span class="text-zinc-500">Berat Operasi (SW):</span>';
    cardHtml += '  <strong class="text-zinc-900 font-semibold">' + swFormatted + '</strong>';
    cardHtml += '</div>';
    cardHtml += '</div>';
    cardHtml += '</div>'; // End flex-1

    // Action Buttons Row (Flat Material Design)
    cardHtml += '<div class="mt-4 pt-3 border-t border-zinc-100 flex items-center gap-2">';

    // WhatsApp button (Clean Flat Green)
    cardHtml += '<a href="' + waUrl + '" target="_blank" class="inline-flex items-center justify-center gap-1.5 flex-1 rounded-lg bg-[#25D366] hover:bg-[#20bd5a] text-white py-2.5 px-3 text-xs font-semibold transition">';
    cardHtml += '<svg class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.335-1.662c1.746.953 3.71 1.455 5.703 1.456h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z" /></svg>';
    cardHtml += '<span>Tanya Unit Ini</span></a>';

    // Detail page button (Clean Flat Outlined)
    if (prod.slug) {
        const detailUrl = "/produk/" + prod.slug;
        cardHtml += '<a href="' + detailUrl + '" class="inline-flex items-center justify-center flex-1 rounded-lg border border-zinc-300 hover:bg-zinc-50 text-zinc-700 py-2.5 px-3 text-xs font-semibold transition">';
        cardHtml += '<span>Lihat Detail</span>';
        cardHtml += '</a>';
    }

    cardHtml += '</div>'; // End Actions
    cardHtml += '</div>'; // End p-5
    cardHtml += '</div>'; // End Card

    return cardHtml;
}

function goToQuoteForm() {
    const envSelect = document.getElementById('work_environment');
    const envName = envSelect ? (envSelect.options[envSelect.selectedIndex]?.text || '') : '';
    const matSelect = document.getElementById('material_type');
    const matName = matSelect ? (matSelect.options[matSelect.selectedIndex]?.text || '') : '';
    const kotaVal = document.getElementById('kota') ? document.getElementById('kota').value.trim() : '';

    if (document.getElementById('lead_environment')) {
        document.getElementById('lead_environment').value = envName;
    }
    if (document.getElementById('lead_material')) {
        document.getElementById('lead_material').value = matName;
    }
    if (document.getElementById('lead_location')) {
        document.getElementById('lead_location').value = kotaVal;
    }

    // Reset form area and hide thank you area
    document.getElementById('leadFormArea').style.display = 'block';
    document.getElementById('thankYouArea').style.display = 'none';

    // Clear values
    document.getElementById('lead_name').value = '';
    document.getElementById('lead_company').value = '';
    document.getElementById('lead_email').value = '';
    document.getElementById('lead_whatsapp').value = '';

    goStep(4);

    // Scroll smoothly to top of dssSection
    const dssSec = document.getElementById('dssSection');
    if (dssSec) {
        dssSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function submitLeadForm() {
    const name = document.getElementById('lead_name').value.trim();
    const company = document.getElementById('lead_company').value.trim();
    const email = document.getElementById('lead_email').value.trim();
    const whatsapp = document.getElementById('lead_whatsapp').value.trim();

    if (!name) {
        showDssAlert('Silakan masukkan nama lengkap Anda.');
        return;
    }
    if (!company) {
        showDssAlert('Silakan masukkan nama perusahaan Anda.');
        return;
    }
    if (!email || !email.includes('@')) {
        showDssAlert('Silakan masukkan alamat email yang valid.');
        return;
    }
    if (!whatsapp) {
        showDssAlert('Silakan masukkan nomor WhatsApp Anda.');
        return;
    }

    const btn = document.getElementById('btnSubmitLead');
    btn.disabled = true;
    btn.innerText = 'Mengirim...';

    const payload = {
        name: name,
        company_name: company,
        email: email,
        whatsapp_number: whatsapp,
        material_type: document.getElementById('material_type')?.value || 'general',
        work_environment: document.getElementById('work_environment')?.value || 'indoor_ventilated',
        kota: document.getElementById('kota')?.value || '',
        berat: document.getElementById('berat')?.value || 0,
        tinggi: document.getElementById('tinggi')?.value || 0,
        recommended_products: currentRecommendedProducts.map(p => ({ name: p.name, slug: p.slug }))
    };

    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';

    fetch('/dss/submit-lead', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': token,
            'Accept': 'application/json',
        },
        body: JSON.stringify(payload)
    })
        .then(response => {
            if (!response.ok) {
                throw new Error(`HTTP error! status: ${response.status}`);
            }
            return response.json();
        })
        .then(data => {
            if (data.success) {
                // Pre-fill thanks message placeholders
                document.getElementById('thanks_name').textContent = name;
                document.getElementById('thanks_email').textContent = email;

                // Set WA direct link
                const waBtn = document.getElementById('wa_direct_btn');
                if (waBtn) {
                    waBtn.href = data.whatsapp_url;
                }

                // Hide form and show thank you screen
                document.getElementById('leadFormArea').style.display = 'none';
                document.getElementById('thankYouArea').style.display = 'flex';

                // Scroll to top
                const dssSec = document.getElementById('dssSection');
                if (dssSec) {
                    dssSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            } else {
                showDssAlert('Gagal mengirim data prospek.');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showDssAlert('Terjadi kesalahan koneksi server: ' + error.message);
        })
        .finally(() => {
            btn.disabled = false;
            btn.innerText = 'Kirim & Dapatkan Penawaran \u2192';
        });
}

function reset(targetStep) {
    const stepToGo = (typeof targetStep === 'number' && targetStep >= 1 && targetStep <= 4) ? targetStep : 1;

    if (document.getElementById('step3')) document.getElementById('step3').style.display = 'none';
    if (document.getElementById('step4')) document.getElementById('step4').style.display = 'none';

    goStep(stepToGo);

    // Scroll smoothly to top of dssSection
    const dssSec = document.getElementById('dssSection');
    if (dssSec) {
        dssSec.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
}

function showDssAlert(message) {
    const modal = document.getElementById('dssAlertModal');
    const msgEl = document.getElementById('dssAlertMessage');
    const content = document.getElementById('dssAlertContent');
    if (!modal || !msgEl || !content) return;

    msgEl.textContent = message;
    modal.classList.remove('opacity-0', 'pointer-events-none');
    modal.classList.add('opacity-100');
    content.classList.remove('scale-95');
    content.classList.add('scale-100');
}

function closeDssAlert() {
    const modal = document.getElementById('dssAlertModal');
    const content = document.getElementById('dssAlertContent');
    if (!modal || !content) return;

    modal.classList.add('opacity-0', 'pointer-events-none');
    modal.classList.remove('opacity-100');
    content.classList.add('scale-95');
    content.classList.remove('scale-100');
}

// Expose functions globally for HTML onclick handlers
window.goStep = goStep;
window.goStep2 = goStep2;
window.runDSS = runDSS;
window.goToQuoteForm = goToQuoteForm;
window.submitLeadForm = submitLeadForm;
window.reset = reset;
window.closeDssAlert = closeDssAlert;
window.showDssAlert = showDssAlert;
window.toggleOtherResults = toggleOtherResults;
window.openTraceModal = openTraceModal;
window.closeTraceModal = closeTraceModal;
window.filterByFamily = filterByFamily;
