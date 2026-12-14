# CBT-HERO — Batch 5I Psychology Word Import

Status: Stage D implementation hardened against Master Document v1.6; automated verification pending.

## Scope V1
- Import only Microsoft Word DOCX. Excel is explicitly outside Psychology V1.
- Target one existing Psychology instrument version in DRAFT and not Preparation-locked.
- Staging → validation → preview → exclude/restore → explicit atomic commit.
- No implicit creation of sections, dimensions, norms, versions, or scoring rules.
- Maximum 200 items and 5 MB per file.
- DOCX statement content is normalized through the supported rich-text allowlist (paragraphs, basic emphasis, sub/superscript, RTL, and simple tables); unsupported/executable markup is rejected.
- Existing media tokens may be referenced only when the media attachment service accepts the active Psychology media.

## Word template
The generated Word template uses Indonesian column labels:
1. Bagian (section_key yang sudah ada)
2. Kode Item (stable key unik)
3. Tipe Respons (SINGLE_CHOICE, MULTIPLE_CHOICE, MOST_LEAST, atau TEXT sesuai section)
4. Urutan
5. Skor Maksimum
6. Pernyataan
7. Pilihan Jawaban (satu pilihan per baris, contoh `A. Teks pilihan`)
8. Pedoman Skor (satu aturan per baris: `KODE_OPSI | KODE_DIMENSI | PERAN | POIN`)
9. Alokasi Dimensi (satu aturan per baris: `KODE_DIMENSI | PERSENTASE`)

Identitas instrumen, kategori, label/nomor versi, model penskoran, susunan Bagian, tipe respons, dan jumlah slot per Bagian pada DOCX harus cocok dengan versi DRAFT tujuan. Setiap Bagian harus memiliki tepat sejumlah slot sesuai rencana (fallback data lama tetap 5, dan jumlah tidak boleh di bawah item existing). Kode dimensi harus sudah dibuat pada versi instrumen. MATRIX biasa memakai satu role SELECT/REVERSE/IGNORE per pasangan opsi-dimensi; MOST_LEAST memakai satu role MOST/LEAST/IGNORE per pasangan opsi-dimensi, tanpa tuple ganda. Nilai LEAST negatif tetap sah dan dijumlahkan langsung. Alokasi Dimensi wajib memuat setiap dimensi tepat satu kali dan total bobot 100% untuk MATRIX maupun MANUAL.

## Acceptance
- DOCX valid, malformed package handling, and macro/embedded-object rejection.
- Document identity/section context matches the selected target version.
- Planned slot count is exact per section; errors identify the Word row.
- Dimension allocation is complete and totals 100%.
- MOST_LEAST uses one role per option/dimension tuple, including IGNORE, with negative LEAST preserved.
- Header/kolom tidak sesuai ditolak.
- SINGLE_CHOICE, MULTIPLE_CHOICE, MOST_LEAST, dan TEXT sesuai section diuji.
- Kode dimensi harus cocok dengan dimensi pada versi.
- Staging tidak menulis item aktif sebelum commit.
- Excluded rows tidak ikut commit.
- Commit atomic, fingerprint invalidated sekali, dan replay commit tidak membuat duplikasi.
- READY/locked version ditolak.
- Permission, audit log, no-store, dan browser preview diuji.
- Academic importer tidak berubah.

## Verification boundary
No local or production database migration has been run. SQL upgrade must be applied once only in disposable CI database for verification before merge.
