@php
    // Display-only normalization. Canonical names and organization IDs are never changed.
    $displayName = static function (string $name, string $type): string {
        $pattern = match ($type) {
            'CONGREGATION' => '/^(?:Jemaat\s+)+/iu',
            'BRANCH_CONGREGATION' => '/^(?:(?:C\s*\.?\s*K\s*\.?|Cabang\s+Kebaktian|Cabang\s+Jemaat)\s+)+/iu',
            'WORSHIP_PLACE' => '/^(?:(?:T\s*\.?\s*K\s*\.?|Tempat\s+Kebaktian)\s+)+/iu',
            'CLASSIS' => '/^(?:Klasis\s+)+/iu',
            default => '/(?!)/u',
        };
        $clean = trim(preg_replace($pattern, '', trim($name)) ?? $name);
        return $clean !== '' ? $clean : trim($name);
    };
    $selectedPlace = $congregations->firstWhere('id', $organizationId);
    $bookIcon = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 5c-3-2-6-2-9-1v15c3-1 6-1 9 1 3-2 6-2 9-1V4c-3-1-6-1-9 1Z"/><path d="M12 5v15"/></svg>';
@endphp
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>Pemesanan MJ & ReHaT · Gereja Toraja</title>
<style>

:root{--maroon:#7a1426;--text:#242933;--muted:#687080;--line:#e0e4eb}*{box-sizing:border-box}body{margin:0;background:#f6f7fa;color:var(--text);font:16px/1.55 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}main{max-width:650px;margin:32px auto;padding:0 18px 32px}.page-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:24px}.brand{display:flex;flex-direction:column;color:var(--maroon)}.brand strong{font-size:28px;line-height:1.1;letter-spacing:1px}.brand span{font-size:10px;font-weight:700;letter-spacing:1px}.header-edition{font-size:10px;letter-spacing:1.2px;color:var(--muted);font-weight:650}h1{font-size:29px;line-height:1.2;margin:0 0 10px;letter-spacing:-.6px}.intro{font-size:14px;color:var(--muted);margin:0 0 24px}.muted{color:var(--muted);font-size:13px}section{background:#fff;border:1px solid var(--line);border-radius:14px;padding:22px;margin:16px 0}h2{display:flex;align-items:center;gap:10px;font-size:18px;line-height:1.4;margin:0 0 18px}h3{font-size:16px;line-height:1.35;margin:0 0 4px}.step{display:inline-grid;place-items:center;flex-shrink:0;width:28px;height:28px;border-radius:50%;font-size:14px;color:var(--maroon);background:#f7e9ed}label{display:block;font-size:14px;font-weight:600;color:#4c5566;margin:14px 0 7px}select,input,textarea{width:100%;font:inherit;font-size:16px;color:var(--text);background:#fff;border:1px solid #c8cfda;border-radius:9px;min-height:50px;padding:12px}textarea{resize:vertical}button,.button{font:inherit;cursor:pointer;min-height:48px;border:0;border-radius:9px;padding:12px 18px;background:var(--maroon);color:#fff;font-weight:650}button:disabled,select:disabled{cursor:default;opacity:.55}small{display:block;color:var(--muted);font-size:12px;margin-top:6px}.selection-fields,.contact-fields{display:grid;gap:0}.search-picker{width:100%;min-height:58px;display:flex;align-items:center;justify-content:space-between;gap:12px;text-align:left;background:#fff;color:var(--text);border:1px solid #c8cfda;padding:12px 14px;font-weight:500}.picker-copy{display:flex;flex-direction:column;gap:4px;min-width:0;flex:1}.picker-line{display:flex;align-items:center;gap:12px;min-width:0}.picker-name{font-size:16px;font-weight:650;overflow-wrap:anywhere;min-width:0}.picker-parent{font-size:12px;color:var(--muted);font-weight:400;display:block;line-height:1.4}.org-badge{display:inline-flex;align-items:center;justify-content:center;border-radius:7px;min-width:58px;min-height:29px;padding:4px 9px;font-size:11px;font-weight:650;background:#e9ecf2;color:#475267;flex-shrink:0}.org-badge.type-BRANCH_CONGREGATION{background:#ece5fa;color:#66518c}.org-badge.type-WORSHIP_PLACE{background:#e3edf8;color:#38658e}.picker-arrow{font-size:24px;font-weight:400;color:#687080;flex-shrink:0}.picker-help{font-size:11px;color:var(--muted);margin:5px 0 0}.selected-context{display:flex;gap:10px;align-items:center;margin:0 0 16px}.selected-context strong{font-size:14px}.publication-list{display:grid;gap:12px}.edition{border:1px solid var(--line);border-radius:10px;padding:16px}.publication-heading{display:flex;gap:12px;align-items:flex-start}.publication-title{min-width:0;flex:1}.publication-title .muted{font-size:12px}.book-icon{display:block;width:30px;flex-shrink:0;color:var(--maroon)}.book-icon svg{display:block;width:30px;height:32px}.publication-rh .book-icon{color:#3268ad}.badge{display:inline-flex;border-radius:7px;font-size:10px;line-height:1.3;font-weight:600;background:#f0f2f6;color:#606a7b;padding:6px 8px;flex-shrink:0;max-width:105px}.existing{background:#f7fbf8;border-color:#d4e5d9}.existing .badge{color:#2f6742;background:#e4efe7}.quantity-label{font-size:12px;color:var(--muted);font-weight:400;margin:12px 0 6px}.quantity-line{display:flex;align-items:center;gap:12px}.quantity-control{display:flex;align-items:center;border:1px solid #c8cfda;border-radius:8px;overflow:hidden;width:190px;max-width:72%}.quantity-control button{width:46px;flex:0 0 46px;min-height:46px;border-radius:0;background:#f4f5f8;color:#465268;font-size:23px;font-weight:400;padding:0}.quantity-control input{min-width:0;width:96px;flex:1;text-align:center;border:0;border-left:1px solid #dce0e7;border-right:1px solid #dce0e7;min-height:46px;padding:8px 2px;border-radius:0;appearance:textfield;-moz-appearance:textfield}.quantity-control input::-webkit-inner-spin-button,.quantity-control input::-webkit-outer-spin-button{-webkit-appearance:none;margin:0}.unit{font-size:13px;color:var(--muted)}.notes{background:#f5f6f9;border-radius:9px;margin:16px 0;padding:12px}.notes summary{font-size:13px;cursor:pointer;color:#495265}.confirmation{display:flex;align-items:flex-start;gap:10px;font-weight:400;font-size:13px;margin:18px 0 12px}.confirmation input{width:20px;height:20px;min-height:20px;margin:1px 0 0;accent-color:var(--maroon);flex-shrink:0;padding:0}.submit-bar{margin-top:18px}.submit-bar button{width:100%;font-size:16px;min-height:52px}.submit-bar small{text-align:center}.success{border-top:4px solid #347451}.success strong{overflow-wrap:anywhere}.receipt-item{padding:12px 0;border-bottom:1px solid #eee}.error{padding:14px;border-radius:10px;background:#fff0f2;color:#a0263c;margin:16px 0}.notice{padding:12px;border-radius:9px;background:#f1f3f7;font-size:13px;margin-top:14px}.picker-dialog{width:min(540px,calc(100% - 24px));padding:0;max-height:88dvh;border:0;border-radius:18px;color:var(--text);box-shadow:0 20px 70px #17213340;background:#fff}.picker-dialog::backdrop{background:#151d2a85}.picker-head{position:sticky;top:0;z-index:1;background:white;padding:18px 20px 12px}.picker-title-row{display:flex;align-items:center;gap:10px;justify-content:space-between}.picker-title-row h2{margin:0;font-size:20px}.picker-close{border:0;background:white;color:#576276;min-width:44px;width:44px;min-height:44px;padding:0;font-size:28px;font-weight:400}.picker-search{margin:8px 0 14px}.picker-types{display:flex;gap:8px;flex-wrap:wrap}.picker-type{background:#f0f2f6;color:#566174;padding:8px 14px;border-radius:24px;min-height:42px;font-size:13px}.picker-type[aria-pressed=true]{background:var(--maroon);color:#fff}.picker-count{font-size:12px;color:var(--muted);margin:14px 0 0}.picker-results{max-height:48dvh;overflow:auto;padding:0 20px 16px;overscroll-behavior:contain}.picker-option{width:100%;display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid var(--line);background:white;color:var(--text);padding:15px 12px;min-height:72px;text-align:left;border-radius:11px;margin:8px 0;font-weight:500}.picker-option[aria-current=true]{background:#fcf4f6;border-color:#e7cbd3}.picker-check{width:24px;height:24px;border:1.5px solid #aeb7c6;border-radius:50%;flex-shrink:0;display:grid;place-items:center;font-size:15px}.picker-option[aria-current=true] .picker-check{background:var(--maroon);border-color:var(--maroon);color:#fff}.picker-empty{font-size:14px;color:var(--muted);padding:16px 0}.picker-grip{display:none}button:focus-visible,input:focus-visible,textarea:focus-visible,summary:focus-visible{outline:2px solid var(--maroon);outline-offset:2px}footer{text-align:center;color:var(--muted);font-size:12px;margin:22px 0 0}
@media(max-width:700px){main{max-width:540px;margin:24px auto;padding:0 14px 28px}section{padding:18px;border-radius:13px}h1{font-size:27px}.page-header{margin-bottom:22px}.intro{font-size:13px}.picker-dialog{margin:auto 0 0;width:100%;max-width:none;border-radius:20px 20px 0 0;padding-bottom:env(safe-area-inset-bottom)}.picker-head{padding:6px 18px 12px}.picker-grip{display:block;width:44px;height:5px;border-radius:8px;background:#c7cdd7;margin:8px auto 16px}.picker-results{max-height:43dvh;padding:0 16px 16px}.picker-title-row h2{font-size:19px}.badge{max-width:86px;font-size:9px}.publication-heading{gap:9px}.book-icon,.book-icon svg{width:26px}.publication-title h3{font-size:15px}.submit-bar{padding-bottom:env(safe-area-inset-bottom)}}
@media print{.no-print,.picker-dialog{display:none!important}body{background:white}main{max-width:none;margin:0;padding:0}section{break-inside:avoid}}


/* TER-ORDER-UI-005: compact mobile status */
.existing{padding:14px;background:#f8fbf9}.compact-order-body{margin:12px 0 0 38px}.order-quantity{font-size:20px;line-height:1.3}.order-quantity span{font-size:13px;font-weight:400;color:#687080}.order-attribution{font-size:12px;color:#687080;line-height:1.6;margin:6px 0 0}.order-attribution strong{font-weight:500;color:#465268}.order-attribution span{white-space:nowrap}.change-help{font-size:13px;color:#687080;line-height:1.6;margin:14px 0 0;padding-top:12px;border-top:1px solid #e4e7ed}.change-help strong{font-weight:600;color:#465268}.order-help{margin-bottom:0}.picker-help{display:none}section>p.muted:last-child{margin-bottom:0}.publication-list{gap:10px}section{margin:14px 0}.publication-heading .badge{font-size:10px;max-width:100px}
@media(max-width:700px){section{padding:16px;margin:12px 0}h2{margin-bottom:14px}.existing{padding:13px}.compact-order-body{margin-left:35px}.order-quantity{font-size:20px}.publication-heading .badge{font-size:9px;max-width:90px}.intro{margin-bottom:18px}.page-header{margin-bottom:18px}.change-help{font-size:12px}}


/* TER-ORDER-ENTERPRISE-006 */
.picker-name{white-space:normal;line-height:1.5}.order-attribution strong{overflow-wrap:anywhere}.order-attribution span{display:block}
.modal-open{overflow:hidden}.review-dialog{width:min(600px,calc(100% - 24px));max-height:90dvh;overflow:auto;border:1px solid var(--line);border-radius:16px;padding:24px;color:var(--text)}.review-dialog::backdrop{background:#151d2a99}.review-header h2{margin-bottom:4px}.review-row{display:grid;gap:5px;padding:13px 0;border-bottom:1px solid var(--line);overflow-wrap:anywhere;white-space:pre-wrap}.review-row>span{font-size:12px;color:var(--muted)}.review-row strong{font-size:15px;font-weight:600}.review-actions{display:grid;gap:10px;margin-top:18px}.secondary{background:#fff;color:var(--maroon);border:1px solid var(--maroon)}
@media(max-width:700px){.picker-dialog[open]{position:fixed;inset:auto;top:var(--picker-top,0px);left:0;margin:0!important;width:100%;height:var(--picker-height,100dvh);max-height:var(--picker-height,100dvh);border-radius:0;display:flex;flex-direction:column;overflow:hidden;padding-bottom:0}.picker-head{position:static;flex:0 0 auto;padding:12px 16px}.picker-grip{display:none}.picker-results{flex:1;min-height:0;max-height:none;overflow-y:auto;padding-bottom:calc(16px + env(safe-area-inset-bottom))}.picker-search{margin-bottom:10px}.picker-count{margin-top:8px}.review-dialog{padding:20px;max-height:94dvh}.search-picker{min-height:70px}.picker-option{min-height:78px}}

.required-label{font-size:10px;font-weight:600;color:var(--maroon);background:#f7e9ed;border-radius:5px;padding:3px 6px;margin-left:6px;white-space:nowrap}.change-help a,.notice a{color:var(--maroon);font-weight:600;text-decoration:underline;text-underline-offset:3px;overflow-wrap:anywhere}
</style></head><body><main>
<header class="page-header"><div class="brand"><strong>SULO</strong><span>TERBITAN GEREJA TORAJA</span></div><span class="header-edition">TERBITAN {{ $editions['mj']->year }}</span></header><h1>Pesan MJ & ReHaT</h1>
<p class="intro">{{ $editions['mj']->name }} · {{ $editions['rh']->name }}</p>
@if($receipt)<section class="success"><h2>Pesanan berhasil dicatat</h2><strong>{{ $receipt['number'] }}</strong><p>{{ $receipt['organization'] }}<br>Penanggung jawab: {{ $receipt['contact_name'] }}</p>
@foreach($receipt['items'] as $item)<div class="receipt-item">{{ $item['edition'] }}<br><strong>{{ number_format($item['quantity'],0,',','.') }} eksemplar</strong></div>@endforeach
<p class="muted">Bukti ini bukan invoice atau konfirmasi pembayaran.</p><button class="no-print" onclick="window.print()">Cetak / Simpan PDF</button></section>@endif
@if($errors->any())<div class="error" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<section class="no-print"><h2><span class="step">1</span> Tempat pelayanan</h2>
<form method="get" action="{{ route('pesan-terbitan.show') }}">
<div class="selection-fields"><div><label for="jemaat">Jemaat / C.K. / T.K.</label><select id="jemaat" name="jemaat" onchange="this.form.submit()"><option value="">Cari dan pilih tempat pelayanan</option>@foreach($congregations as $option)
@php($placeLabel = $option->type_label.' '.$displayName($option->official_name, $option->type_code).' — Klasis '.$displayName($option->klasis_label, 'CLASSIS'))
<option value="{{ $option->id }}" data-type="{{ $option->type_code }}" data-name="{{ $placeLabel }}" data-parent="{{ $option->parent_label ? 'Induk: Jemaat '.$displayName($option->parent_label, 'CONGREGATION') : '' }}" data-search="{{ $placeLabel }} {{ $option->official_name }} {{ $option->parent_label }}" @selected($organizationId === $option->id)>{{ $placeLabel }}{{ $option->parent_label ? ' · Induk: Jemaat '.$displayName($option->parent_label, 'CONGREGATION') : '' }}</option>@endforeach</select><small>Pastikan nama tempat pelayanan dan Klasis sudah sesuai.</small></div></div>
<noscript><button type="submit">Periksa pesanan</button></noscript>
</form><p class="muted">Satu pesanan per tempat pelayanan untuk setiap edisi.</p></section>
@if($summary)
@php($available = collect($summary['items'])->contains(fn($item) => $item['can_order']))
<form method="post" action="{{ route('pesan-terbitan.store') }}" class="no-print" id="publication-order-form">@csrf
<input type="hidden" name="klasis_id" value="{{ $klasisId }}"><input type="hidden" name="organization_id" value="{{ $organizationId }}">
<section><h2><span class="step">2</span> Jumlah pesanan</h2>

<div class="publication-list">@foreach($editions as $key => $edition)
@php($item = $summary['items'][$key])
<div class="edition {{ $item['exists'] ? 'existing' : '' }} publication-{{ $key }}"><div class="publication-heading"><span class="book-icon">{!! $bookIcon !!}</span><div class="publication-title"><h3>{{ $key === 'mj' ? 'Membangun Jemaat' : 'ReHaT' }}</h3><div class="muted">{{ $key === 'mj' ? 'Edisi '.$edition->year : $edition->name }}</div></div><span class="badge">{{ $item['message'] }}</span></div>
@if($item['exists'])
<div class="compact-order-body"><strong class="order-quantity">{{ number_format($item['quantity'],0,',','.') }} <span>eksemplar</span></strong><p class="order-attribution">Pemesan: <strong>{{ $item['ordered_by'] }}</strong> <span>· {{ $item['recorded_date'] }}</span></p></div>
@elseif($item['can_order'])
<label class="quantity-label" for="{{ $key }}_quantity">Jumlah eksemplar</label><div class="quantity-line"><div class="quantity-control"><button type="button" data-quantity="{{ $key }}_quantity" data-delta="-1" aria-label="Kurangi jumlah {{ $key === 'mj' ? 'MJ' : 'ReHaT' }}">−</button><input id="{{ $key }}_quantity" name="{{ $key }}_quantity" type="number" min="0" max="100000" step="1" inputmode="numeric" value="{{ old($key.'_quantity',0) }}"><button type="button" data-quantity="{{ $key }}_quantity" data-delta="1" aria-label="Tambah jumlah {{ $key === 'mj' ? 'MJ' : 'ReHaT' }}">+</button></div><span class="unit">eksemplar</span></div>
@else<p class="muted">Pemesanan edisi ini sedang ditutup. Hubungi petugas Terbitan.</p>@endif
</div>@endforeach</div>
@if(collect($summary['items'])->contains(fn($item) => $item['exists']))<p class="change-help">Perubahan pesanan: hubungi <a href="https://wa.me/{{ $kontak['wa'] }}" target="_blank" rel="noopener noreferrer">{{ $kontak['nama'] }} · {{ $kontak['tampil'] }}</a>.</p>@endif
@if($available)<p class="muted order-help">Isi jumlah terbitan yang belum dipesan.</p>@elseif(! collect($summary['items'])->contains(fn($item) => $item['exists']))<div class="notice">Pemesanan sedang ditutup.</div>@endif
</section>
@if($available)<section><h2><span class="step">3</span> Penanggung jawab</h2><p class="muted">Nama lengkap, nomor WhatsApp, dan alamat penerimaan wajib diisi.</p>
<p class="muted">Isi hanya jika Anda berwenang menyampaikan pesanan atas nama Jemaat / C.K. / T.K. yang dipilih.</p>
<div class="contact-fields"><div><label for="contact_name">Nama lengkap <span class="required-label">Wajib diisi</span></label><input id="contact_name" name="contact_name" required maxlength="120" autocomplete="name" value="{{ old('contact_name') }}"></div><div><label for="contact_phone">Nomor WhatsApp <span class="required-label">Wajib diisi</span></label><input id="contact_phone" name="contact_phone" type="tel" required maxlength="21" autocomplete="tel" value="{{ old('contact_phone') }}"></div></div>
<label for="delivery_address">Alamat penerimaan <span class="required-label">Wajib diisi</span></label><textarea id="delivery_address" name="delivery_address" rows="3" maxlength="1000" required>{{ old('delivery_address') }}</textarea><small>Alamat dicatat untuk koordinasi petugas; pengiriman diatur terpisah.</small>
<details class="notes" @if(old('notes')) open @endif><summary>Tambah catatan (opsional)</summary><label for="notes">Catatan tambahan</label><textarea id="notes" name="notes" rows="2" maxlength="1000">{{ old('notes') }}</textarea></details>
<div style="display:none" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
<label class="confirmation"><input type="checkbox" name="confirmation" value="1" required @checked(old('confirmation'))> <span>Saya berwenang memesan dan sudah memeriksa tempat pelayanan, edisi, serta jumlahnya.</span></label>
<p class="muted">Nama lengkap Anda akan ditampilkan pada pemeriksaan pesanan tempat pelayanan. Nomor WhatsApp dan alamat tidak ditampilkan kepada pengunjung lain.</p>
<div class="submit-bar"><button type="submit">Tinjau Pesanan</button><small>Pesanan dikirim setelah Anda mengonfirmasi ringkasannya.</small></div></section>@endif
</form>
@endif
<noscript><p class="notice">Aktifkan JavaScript untuk meninjau dan mengirim pesanan.</p></noscript>
<footer class="no-print">SULO · Terbitan Gereja Toraja</footer>
</main>
<dialog id="org-picker-dialog" class="picker-dialog" aria-labelledby="org-picker-title">
<div class="picker-head"><span class="picker-grip" aria-hidden="true"></span><div class="picker-title-row"><h2 id="org-picker-title">Pilih tempat pelayanan</h2><button type="button" class="picker-close" aria-label="Tutup pilihan">×</button></div>
<label for="org-picker-search" class="muted">Cari nama jemaat, Klasis, atau induk</label><input id="org-picker-search" class="picker-search" type="search" autocomplete="off" placeholder="Ketik nama…">
<div class="picker-types" aria-label="Jenis tempat pelayanan"></div><p class="picker-count" role="status" aria-live="polite"></p></div>
<div class="picker-results"></div></dialog>
<script>
(() => {
 const dialog = document.getElementById('org-picker-dialog');
 if (!dialog || typeof dialog.showModal !== 'function') return;
 const search=dialog.querySelector('input'), results=dialog.querySelector('.picker-results'), chips=dialog.querySelector('.picker-types'), count=dialog.querySelector('.picker-count');
 let active=null, type='', trigger=null;
 const syncViewport=()=>{const viewport=window.visualViewport;dialog.style.setProperty('--picker-height',(viewport?.height||window.innerHeight)+'px');dialog.style.setProperty('--picker-top',(viewport?.offsetTop||0)+'px');};
 window.visualViewport?.addEventListener('resize',syncViewport);window.visualViewport?.addEventListener('scroll',syncViewport);window.addEventListener('resize',syncViewport);
 const norm=value=>value.normalize('NFKD').replace(/[\u0300-\u036f]/g,'').toLocaleLowerCase('id').replace(/[’'`]/g,'').trim();

 function optionContent(option){
  const copy=document.createElement('span');copy.className='picker-copy';
  const line=document.createElement('span');line.className='picker-line';
  if(option?.dataset.badge){const badge=document.createElement('span');badge.className='org-badge type-'+option.dataset.type;badge.textContent=option.dataset.badge;line.append(badge);}
  const name=document.createElement('span');name.className='picker-name';name.textContent=option?.dataset.name||option?.textContent||'Pilih';line.append(name);copy.append(line);
  if(option?.dataset.parent){const parent=document.createElement('span');parent.className='picker-parent';parent.textContent=option.dataset.parent;copy.append(parent);}
  return copy;
 }

 function render(){
  results.replaceChildren();
  const tokens=norm(search.value).split(/\s+/).filter(Boolean);
  const choices=[...active.options].filter(o=>o.value && (!type || o.dataset.type===type) && tokens.every(word=>norm((o.dataset.search||'')+' '+o.textContent).includes(word)));
  count.textContent=choices.length+' pilihan ditemukan';
  for(const option of choices){
   const button=document.createElement('button');button.type='button';button.className='picker-option';
   button.setAttribute('aria-current',String(option.value===active.value));
   button.append(optionContent(option));
   const check=document.createElement('span');check.className='picker-check';check.textContent=option.value===active.value?'✓':'';check.setAttribute('aria-hidden','true');button.append(check);
   button.addEventListener('click',()=>{active.value=option.value;dialog.close();active.dispatchEvent(new Event('change',{bubbles:true}));});
   results.append(button);
  }
  if(!choices.length){const message=document.createElement('p');message.className='picker-empty';message.textContent='Tidak ada hasil. Coba nama lain atau ubah jenis pilihan.';results.append(message);}
 }
 function open(select,button){
  active=select;trigger=button;type='';search.value='';chips.replaceChildren();
  document.getElementById('org-picker-title').textContent=select.id==='klasis'?'Pilih Klasis':'Pilih Jemaat / C.K. / T.K.';
  search.placeholder='Cari nama jemaat, Klasis, atau induk…';
  if(select.id==='jemaat')for(const [value,label] of [['','Semua'],['CONGREGATION','Jemaat'],['BRANCH_CONGREGATION','C.K.'],['WORSHIP_PLACE','T.K.']]){
   const chip=document.createElement('button');chip.type='button';chip.className='picker-type';chip.textContent=label;chip.dataset.type=value;chip.setAttribute('aria-pressed',String(value===''));
   chip.addEventListener('click',()=>{type=value;for(const c of chips.children)c.setAttribute('aria-pressed',String(c===chip));render();});chips.append(chip);
  }
  render();dialog.showModal();document.body.classList.add('modal-open');syncViewport();search.focus({preventScroll:true});
 }
 dialog.querySelector('.picker-close').addEventListener('click',()=>dialog.close());
 dialog.addEventListener('close',()=>{document.body.classList.remove('modal-open');search.blur();trigger?.setAttribute('aria-expanded','false');trigger?.focus();});
 dialog.addEventListener('click',event=>{if(event.target===dialog){const rect=dialog.getBoundingClientRect();if(event.clientX<rect.left||event.clientX>rect.right||event.clientY<rect.top||event.clientY>rect.bottom)dialog.close();}});
 search.addEventListener('input',render);
 search.addEventListener('keydown',event=>{if(event.key==='ArrowDown'){event.preventDefault();results.querySelector('button')?.focus();}if(event.key==='Enter'){event.preventDefault();const items=results.querySelectorAll('button');if(items.length===1)items[0].click();}});
 results.addEventListener('keydown',event=>{const list=[...results.querySelectorAll('button')],index=list.indexOf(document.activeElement);if(event.key==='ArrowDown'){event.preventDefault();list[Math.min(index+1,list.length-1)]?.focus();}else if(event.key==='ArrowUp'){event.preventDefault();if(index<=0)search.focus();else list[index-1].focus();}});
 for(const id of ['klasis','jemaat']){
  const select=document.getElementById(id);if(!select)continue;
  const button=document.createElement('button');button.type='button';button.id=id+'-picker';button.className='search-picker';button.disabled=select.disabled;button.setAttribute('aria-haspopup','dialog');button.setAttribute('aria-expanded','false');button.setAttribute('aria-controls',dialog.id);
  const label=optionContent(select.selectedOptions[0]);const arrow=document.createElement('span');arrow.className='picker-arrow';arrow.textContent='›';arrow.setAttribute('aria-hidden','true');button.append(label,arrow);
  button.addEventListener('click',()=>{button.setAttribute('aria-expanded','true');open(select,button);});
  select.hidden=true;select.after(button);document.querySelector('label[for="'+id+'"]')?.setAttribute('for',button.id);
  const help=document.createElement('p');help.className='picker-help';help.textContent=id==='klasis'?'Ketuk untuk mencari Klasis.':'Cari Jemaat, C.K., T.K., atau nama induknya.';button.after(help);
 }
})();
</script>


<script>
(() => {
 const bounded=(value,min,max)=>Math.min(max,Math.max(min,value));
 const update=input=>{const value=Number(input.value);for(const button of document.querySelectorAll('[data-quantity="'+input.id+'"]')){const delta=Number(button.dataset.delta);button.disabled=Number.isFinite(value)&&(delta<0?value<=Number(input.min):value>=Number(input.max));}};
 for(const button of document.querySelectorAll('[data-quantity]')){
  const input=document.getElementById(button.dataset.quantity);if(!input)continue;
  button.addEventListener('click',()=>{const raw=Number(input.value),value=Number.isFinite(raw)?Math.trunc(raw):0;input.value=String(bounded(value+Number(button.dataset.delta),Number(input.min||0),Number(input.max||100000)));input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));});
 }
 for(const input of document.querySelectorAll('.quantity-control input')){input.addEventListener('input',()=>update(input));update(input);}
})();
</script>


<dialog id="order-review" class="review-dialog" aria-labelledby="review-title">
<div class="review-header"><h2 id="review-title">Konfirmasi pesanan</h2><p class="muted">Periksa kembali sebelum mengirim.</p></div>
<div id="review-content"></div>
<p class="notice">Satu pesanan per tempat pelayanan untuk setiap edisi. Perubahan setelah dikirim: hubungi <a href="https://wa.me/{{ $kontak['wa'] }}" target="_blank" rel="noopener noreferrer">{{ $kontak['nama'] }} · {{ $kontak['tampil'] }}</a>.</p>
<p id="review-error" class="error" role="alert" hidden></p>
<div class="review-actions"><button type="button" id="review-send">Konfirmasi &amp; Kirim</button><button type="button" id="review-back" class="secondary">Kembali Ubah</button></div>
</dialog>
<script>
(() => {
 const form=document.getElementById('publication-order-form'),review=document.getElementById('order-review');
 if(!form||!form.querySelector('[type="submit"]'))return;
 const content=document.getElementById('review-content'),error=document.getElementById('review-error'),send=document.getElementById('review-send');
 let snapshot='',sending=false;
 const fields=()=>JSON.stringify([...new FormData(form).entries()]);
 const row=(label,value)=>{const box=document.createElement('div');box.className='review-row';const title=document.createElement('span');title.textContent=label;const text=document.createElement('strong');text.textContent=value;box.append(title,text);content.append(box);};
 form.addEventListener('submit',event=>{
  event.preventDefault();if(sending||!form.reportValidity())return;
  const mj=Number(form.elements.mj_quantity?.value||0),rh=Number(form.elements.rh_quantity?.value||0);
  if(mj+rh<=0){alert('Isi jumlah minimal satu terbitan.');return;}
  if(typeof review.showModal!=='function'){alert('Gunakan browser terbaru untuk konfirmasi pesanan.');return;}
  content.replaceChildren();error.hidden=true;
  row('Tempat pelayanan',document.getElementById('jemaat').selectedOptions[0].dataset.name);
  for(const [key,label] of [['contact_name','Nama pemesan'],['contact_phone','Nomor WhatsApp'],['delivery_address','Alamat penerimaan'],['notes','Catatan']]){const value=form.elements[key]?.value.trim();if(value)row(label,value);}
  for(const [key,qty] of [['mj',mj],['rh',rh]]){if(qty>0)row(document.querySelector('.publication-'+key+' .publication-title').textContent.trim(),qty.toLocaleString('id-ID')+' eksemplar');}
  snapshot=fields();review.showModal();document.body.classList.add('modal-open');document.getElementById('review-back').focus();
 });
 document.getElementById('review-back').addEventListener('click',()=>review.close());
 review.addEventListener('close',()=>{document.body.classList.remove('modal-open');form.querySelector('[type="submit"]')?.focus();});
 send.addEventListener('click',()=>{
  if(sending)return;
  if(snapshot!==fields()||!form.reportValidity()){error.textContent='Data berubah. Kembali untuk meninjau pesanan lagi.';error.hidden=false;return;}
  sending=true;send.disabled=true;send.textContent='Mengirim…';
  HTMLFormElement.prototype.submit.call(form);
 });
 window.addEventListener('pageshow',()=>{sending=false;send.disabled=false;send.textContent='Konfirmasi & Kirim';});
})();
</script>

</body></html>
