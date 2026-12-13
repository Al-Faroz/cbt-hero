# CBT-HERO — Batch 5I Psychology Word Import

Status: implementation port on current main; verification pending.

## Scope V1
- Import only Microsoft Word DOCX. Excel is explicitly outside Psychology V1.
- Target one existing Psychology instrument version in DRAFT and not Preparation-locked.
- Staging → validation → preview → exclude/restore → explicit atomic commit.
- No implicit creation of sections, dimensions, norms, versions, or scoring rules.
- Maximum 200 items and 5 MB per file.
- Content is converted to escaped plain text; embedded executable markup is not trusted.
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

Kode dimensi harus sudah dibuat pada versi instrumen. Peran scoring untuk Forced Choice adalah MOST, LEAST, atau IGNORE; mode lain memakai SELECT atau IGNORE. Reverse scoring tetap ditolak.

## Acceptance
- DOCX valid dan malformed package handling.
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
