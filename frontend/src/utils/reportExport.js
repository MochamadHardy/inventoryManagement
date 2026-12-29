import api from '../api/axios';

/**
 * Unduh file Excel laporan penjualan & laba kotor sesuai filter aktif.
 */
export async function downloadSalesProfitExcel(filters = {}) {
  const params = {};
  if (filters.branch_id) params.branch_id = filters.branch_id;
  if (filters.cashier_id) params.cashier_id = filters.cashier_id;
  if (filters.payment_method) params.payment_method = filters.payment_method;
  if (filters.date_from) params.date_from = filters.date_from;
  if (filters.date_to) params.date_to = filters.date_to;

  const res = await api.get('/reports/export/excel', {
    params,
    responseType: 'blob',
  });

  const blob = new Blob([res.data], {
    type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
  });
  const blobUrl = URL.createObjectURL(blob);

  const stamp = new Date().toISOString().slice(0, 10);
  const link = document.createElement('a');
  link.href = blobUrl;
  link.download = `laporan-penjualan-laba-${stamp}.xlsx`;
  document.body.appendChild(link);
  link.click();
  document.body.removeChild(link);

  setTimeout(() => URL.revokeObjectURL(blobUrl), 3000);
}
