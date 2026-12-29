<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8" />
  <title>Nota {{ $sale->invoice_number }}</title>
  <style>
    @page {
      margin: {{ $size === 'a4' ? '15mm' : '3mm' }};
    }

    * {
      box-sizing: border-box;
    }

    body {
      font-family: {{ $size === 'a4' ? "'DejaVu Sans', sans-serif" : "'DejaVu Sans Mono', monospace" }};
      font-size: {{ $size === '58mm' ? '8.5px' : ($size === '80mm' ? '10px' : '12px') }};
      color: #111;
      margin: 0;
      padding: 0;
      line-height: 1.35;
    }

    .text-center { text-align: center; }
    .text-right { text-align: right; }
    .text-left { text-align: left; }
    .fw-bold { font-weight: bold; }
    .muted { color: #555; }

    .store-header {
      text-align: center;
      margin-bottom: 6px;
    }

    .store-title {
      font-size: {{ $size === '58mm' ? '11px' : ($size === '80mm' ? '13px' : '18px') }};
      font-weight: bold;
      text-transform: uppercase;
      margin-bottom: 2px;
    }

    .divider {
      border-top: 1px dashed #444;
      margin: 6px 0;
    }

    table {
      width: 100%;
      border-collapse: collapse;
    }

    .meta-table td {
      padding: 1px 0;
      vertical-align: top;
    }

    .item-block {
      margin-bottom: 5px;
    }

    .item-name {
      font-weight: bold;
    }

    .summary-table td {
      padding: 2px 0;
    }

    .total-row td {
      border-top: 1px dashed #444;
      border-bottom: 1px dashed #444;
      padding: 4px 0;
      font-size: {{ $size === '58mm' ? '10px' : ($size === '80mm' ? '12px' : '14px') }};
      font-weight: bold;
    }

    .a4-table {
      margin-top: 10px;
      margin-bottom: 12px;
    }

    .a4-table th,
    .a4-table td {
      border: 1px solid #ddd;
      padding: 6px 8px;
    }

    .a4-table th {
      background-color: #f3f4f6;
      text-transform: uppercase;
      font-size: 10px;
    }

    .footer {
      text-align: center;
      margin-top: 10px;
      font-size: {{ $size === '58mm' ? '8px' : ($size === '80mm' ? '9px' : '11px') }};
    }
  </style>
</head>
<body>
  <!-- Header Toko / Cabang -->
  <div class="store-header">
    <div class="store-title">{{ $sale->branch?->name ?? 'Multi-Branch POS' }}</div>
    @if($sale->branch?->code)
      <div class="muted">[{{ $sale->branch->code }}]</div>
    @endif
    @if($sale->branch?->address)
      <div>{{ $sale->branch->address }}</div>
    @endif
    @if($sale->branch?->phone)
      <div>Telp: {{ $sale->branch->phone }}</div>
    @endif
  </div>

  <div class="divider"></div>

  <!-- Info Invoice -->
  <table class="meta-table">
    <tr>
      <td style="width: 34%;">No. Nota</td>
      <td>: <span class="fw-bold">{{ $sale->invoice_number }}</span></td>
    </tr>
    <tr>
      <td>Tanggal</td>
      <td>: {{ $sale->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</td>
    </tr>
    <tr>
      <td>Kasir</td>
      <td>: {{ $sale->cashier?->name ?? '-' }}</td>
    </tr>
    <tr>
      <td>Pelanggan</td>
      <td>: {{ $sale->customer_name ?? 'Pelanggan Umum' }}</td>
    </tr>
  </table>

  <div class="divider"></div>

  @if($size === 'a4')
    <!-- Format Tabel A4 -->
    <table class="a4-table">
      <thead>
        <tr>
          <th class="text-center" style="width: 30px;">#</th>
          <th class="text-left">Produk &amp; Varian</th>
          <th class="text-center">Qty</th>
          <th class="text-right">Harga Satuan</th>
          <th class="text-right">Diskon</th>
          <th class="text-right">Subtotal</th>
        </tr>
      </thead>
      <tbody>
        @foreach($sale->items as $idx => $item)
          <tr>
            <td class="text-center">{{ $idx + 1 }}</td>
            <td>
              <div class="fw-bold">{{ $item->variant?->product?->name }}</div>
              <div class="muted">{{ $item->variant?->variant_name }} ({{ $item->variant?->sku }})</div>
            </td>
            <td class="text-center">
              {{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}
              {{ $item->unit?->short_name ?? 'pcs' }}
            </td>
            <td class="text-right">Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}</td>
            <td class="text-right">
              {{ (float) $item->discount_per_item > 0 ? '-Rp ' . number_format((float) $item->discount_per_item, 0, ',', '.') : '-' }}
            </td>
            <td class="text-right fw-bold">Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @else
    <!-- Format Compact Struk Thermal 58mm / 80mm -->
    @foreach($sale->items as $item)
      <div class="item-block">
        <div class="item-name">
          {{ $item->variant?->product?->name }} - {{ $item->variant?->variant_name }}
        </div>
        <table>
          <tr>
            <td class="text-left">
              {{ rtrim(rtrim(number_format((float) $item->quantity, 2, ',', '.'), '0'), ',') }}
              {{ $item->unit?->short_name ?? 'pcs' }}
              x Rp {{ number_format((float) $item->unit_price, 0, ',', '.') }}
            </td>
            <td class="text-right fw-bold">
              Rp {{ number_format((float) $item->subtotal, 0, ',', '.') }}
            </td>
          </tr>
          @if((float) $item->discount_per_item > 0)
            <tr>
              <td colspan="2" class="muted">
                Diskon item: -Rp {{ number_format((float) $item->discount_per_item, 0, ',', '.') }}/unit
              </td>
            </tr>
          @endif
        </table>
      </div>
    @endforeach

    <div class="divider"></div>
  @endif

  <!-- Ringkasan Pembayaran -->
  <table class="summary-table">
    <tr>
      <td>Subtotal</td>
      <td class="text-right">Rp {{ number_format((float) $sale->subtotal, 0, ',', '.') }}</td>
    </tr>
    @if((float) $sale->discount_amount > 0)
      <tr>
        <td>Diskon Nota</td>
        <td class="text-right">-Rp {{ number_format((float) $sale->discount_amount, 0, ',', '.') }}</td>
      </tr>
    @endif
    <tr class="total-row">
      <td>TOTAL</td>
      <td class="text-right">Rp {{ number_format((float) $sale->final_amount, 0, ',', '.') }}</td>
    </tr>
    <tr>
      <td>Bayar ({{ strtoupper($sale->payment_method) }})</td>
      <td class="text-right">Rp {{ number_format((float) $sale->paid_amount, 0, ',', '.') }}</td>
    </tr>
    <tr>
      <td class="fw-bold">Kembali</td>
      <td class="text-right fw-bold">Rp {{ number_format((float) $sale->change_amount, 0, ',', '.') }}</td>
    </tr>
  </table>

  @if($sale->notes)
    <div style="margin-top: 4px;" class="muted">
      Catatan: {{ $sale->notes }}
    </div>
  @endif

  <div class="divider"></div>

  <!-- Footer Terima Kasih -->
  <div class="footer">
    <div class="fw-bold">Terima Kasih Atas Kunjungan Anda!</div>
    <div class="muted">Simpan struk ini sebagai bukti pembayaran yang sah.</div>
  </div>
</body>
</html>
