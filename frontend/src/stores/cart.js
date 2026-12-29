import { defineStore } from 'pinia';
import api from '../api/axios';

/**
 * Hitung harga satuan aktif (eceran vs grosir) & konversi base unit untuk satu baris keranjang.
 */
export function resolveCartLinePricing(item) {
  const units = item.units || [];
  const baseUnit = units.find((u) => u.is_base_unit) || units[0] || {
    unit_id: item.unit_id,
    short_name: 'pcs',
    conversion_factor: 1,
    is_base_unit: true,
  };

  const selectedUnit = units.find((u) => Number(u.unit_id) === Number(item.unit_id)) || baseUnit;
  const conversionFactor = Number(selectedUnit?.conversion_factor || 1) > 0
    ? Number(selectedUnit.conversion_factor)
    : 1;

  const qty = Math.max(0, Number(item.quantity || 0));
  const baseQty = Number((qty * conversionFactor).toFixed(2));
  const prices = item.prices || [];

  // 1. Cari aturan harga spesifik untuk satuan yang dipilih
  let matchingPrices = prices
    .filter((p) => Number(p.unit_id) === Number(selectedUnit?.unit_id) && qty >= Number(p.min_quantity || 1))
    .sort((a, b) => Number(b.min_quantity) - Number(a.min_quantity));

  let matched = matchingPrices[0] || null;
  let multiplier = 1;

  // 2. Fallback: pakai harga satuan dasar berdasarkan total baseQty * conversionFactor
  if (!matched && baseUnit) {
    const baseCandidates = prices
      .filter((p) => Number(p.unit_id) === Number(baseUnit.unit_id) && baseQty >= Number(p.min_quantity || 1))
      .sort((a, b) => Number(b.min_quantity) - Number(a.min_quantity));

    matched = baseCandidates[0] || prices
      .filter((p) => Number(p.unit_id) === Number(baseUnit.unit_id))
      .sort((a, b) => Number(a.min_quantity) - Number(b.min_quantity))[0] || null;

    multiplier = conversionFactor;
  }

  if (!matched && prices.length > 0) {
    matched = [...prices].sort((a, b) => Number(a.min_quantity) - Number(b.min_quantity))[0];
    multiplier = 1;
  }

  const unitPrice = matched ? Number((Number(matched.selling_price) * multiplier).toFixed(2)) : 0;
  const priceType = matched?.price_type || 'retail';
  const discountPerItem = Math.min(unitPrice, Math.max(0, Number(item.discount_per_item || 0)));
  const netUnitPrice = Math.max(0, unitPrice - discountPerItem);
  const lineSubtotal = Number((netUnitPrice * qty).toFixed(2));

  return {
    unitName: selectedUnit?.short_name || 'pcs',
    conversionFactor,
    baseQty,
    unitPrice,
    priceType,
    discountPerItem,
    netUnitPrice,
    lineSubtotal,
  };
}

export const useCartStore = defineStore('cart', {
  state: () => ({
    branchId: null,
    items: [],
    customerName: 'Pelanggan Umum',
    invoiceDiscount: 0,
    paymentMethod: 'cash',
    paidAmount: 0,
    notes: '',
    submitting: false,
  }),

  getters: {
    enrichedItems: (state) =>
      state.items.map((item) => ({
        ...item,
        pricing: resolveCartLinePricing(item),
      })),

    totalItemsCount: (state) =>
      state.items.reduce((sum, item) => sum + Number(item.quantity || 0), 0),

    subtotal() {
      return Number(
        this.enrichedItems
          .reduce((sum, item) => sum + item.pricing.lineSubtotal, 0)
          .toFixed(2)
      );
    },

    safeInvoiceDiscount() {
      return Math.min(this.subtotal, Math.max(0, Number(this.invoiceDiscount || 0)));
    },

    finalAmount() {
      return Number(Math.max(0, this.subtotal - this.safeInvoiceDiscount).toFixed(2));
    },

    changeAmount() {
      if (this.paymentMethod !== 'cash') return 0;
      return Number(Math.max(0, Number(this.paidAmount || 0) - this.finalAmount).toFixed(2));
    },

    isPaymentSufficient() {
      if (this.items.length === 0) return false;
      if (this.paymentMethod !== 'cash') return true;
      return Number(this.paidAmount || 0) >= this.finalAmount;
    },
  },

  actions: {
    setBranch(branchId) {
      if (Number(this.branchId) !== Number(branchId)) {
        this.branchId = branchId;
        this.clearCart();
      }
    },

    getReservedBaseQtyForVariant(variantId, excludeIndex = -1) {
      return this.items.reduce((total, item, idx) => {
        if (idx === excludeIndex || Number(item.product_variant_id) !== Number(variantId)) {
          return total;
        }
        return total + resolveCartLinePricing(item).baseQty;
      }, 0);
    },

    addVariant(variant) {
      const availableStock = Number(variant.branch_stock?.quantity || 0);
      if (availableStock <= 0) {
        return {
          success: false,
          message: `Stok '${variant.product?.name} (${variant.variant_name})' sedang kosong di cabang ini.`,
        };
      }

      const rawUnits = (variant.product?.product_units || []).map((pu) => ({
        unit_id: pu.unit_id,
        name: pu.unit?.name || pu.unit?.short_name || 'Pcs',
        short_name: pu.unit?.short_name || 'pcs',
        conversion_factor: Number(pu.conversion_factor || 1),
        is_base_unit: Boolean(pu.is_base_unit),
      }));

      const baseUnit = rawUnits.find((u) => u.is_base_unit) || rawUnits[0] || {
        unit_id: variant.prices?.[0]?.unit_id || null,
        name: 'Pieces',
        short_name: 'pcs',
        conversion_factor: 1,
        is_base_unit: true,
      };

      const unitsList = rawUnits.length > 0 ? rawUnits : [baseUnit];

      // Jika varian dengan base unit sudah ada di keranjang, tambahkan qty-nya
      const existingIdx = this.items.findIndex(
        (i) =>
          Number(i.product_variant_id) === Number(variant.id) &&
          Number(i.unit_id) === Number(baseUnit.unit_id)
      );

      if (existingIdx !== -1) {
        const current = this.items[existingIdx];
        const nextQty = Number(current.quantity) + 1;
        const usedOthers = this.getReservedBaseQtyForVariant(variant.id, existingIdx);
        const factor = resolveCartLinePricing(current).conversionFactor;

        if (usedOthers + nextQty * factor > availableStock) {
          return {
            success: false,
            message: `Stok maksimal untuk '${variant.product?.name} (${variant.variant_name})' hanya ${availableStock} ${baseUnit.short_name}.`,
          };
        }

        current.quantity = nextQty;
        return { success: true, message: `${variant.product?.name} (+1)` };
      }

      const usedBase = this.getReservedBaseQtyForVariant(variant.id);
      if (usedBase + Number(baseUnit.conversion_factor || 1) > availableStock) {
        return {
          success: false,
          message: `Stok tersisa (${availableStock}) tidak mencukupi.`,
        };
      }

      this.items.push({
        product_variant_id: variant.id,
        sku: variant.sku,
        barcode: variant.barcode,
        product_name: variant.product?.name || 'Produk',
        variant_name: variant.variant_name,
        available_base_stock: availableStock,
        units: unitsList,
        prices: variant.prices || [],
        unit_id: baseUnit.unit_id,
        quantity: 1,
        discount_per_item: 0,
      });

      return { success: true, message: `${variant.product?.name} ditambahkan ke keranjang.` };
    },

    updateItemQuantity(index, newQty) {
      const item = this.items[index];
      if (!item) return { success: false };

      const parsed = Math.max(0, Number(newQty || 0));
      if (parsed <= 0) {
        this.removeItem(index);
        return { success: true };
      }

      const factor = resolveCartLinePricing(item).conversionFactor;
      const usedOthers = this.getReservedBaseQtyForVariant(item.product_variant_id, index);
      if (usedOthers + parsed * factor > item.available_base_stock) {
        return {
          success: false,
          message: `Stok tidak mencukupi. Tersisa maksimal ${item.available_base_stock} (base unit).`,
        };
      }

      item.quantity = parsed;
      return { success: true };
    },

    updateItemUnit(index, newUnitId) {
      const item = this.items[index];
      if (!item) return { success: false };

      const targetUnit = item.units.find((u) => Number(u.unit_id) === Number(newUnitId));
      if (!targetUnit) return { success: false };

      const factor = Number(targetUnit.conversion_factor || 1);
      const usedOthers = this.getReservedBaseQtyForVariant(item.product_variant_id, index);
      if (usedOthers + Number(item.quantity) * factor > item.available_base_stock) {
        return {
          success: false,
          message: `Stok (${item.available_base_stock}) tidak cukup untuk ${item.quantity} ${targetUnit.short_name} (${item.quantity * factor} base unit).`,
        };
      }

      item.unit_id = Number(newUnitId);
      return { success: true };
    },

    updateItemDiscount(index, discountVal) {
      const item = this.items[index];
      if (!item) return;
      const maxPrice = resolveCartLinePricing(item).unitPrice;
      item.discount_per_item = Math.min(maxPrice, Math.max(0, Number(discountVal || 0)));
    },

    removeItem(index) {
      this.items.splice(index, 1);
    },

    clearCart() {
      this.items = [];
      this.customerName = 'Pelanggan Umum';
      this.invoiceDiscount = 0;
      this.paymentMethod = 'cash';
      this.paidAmount = 0;
      this.notes = '';
    },

    async submitCheckout() {
      this.submitting = true;
      try {
        const paid =
          this.paymentMethod === 'cash'
            ? Number(this.paidAmount || 0)
            : this.finalAmount;

        const payload = {
          branch_id: this.branchId,
          customer_name: this.customerName,
          discount_amount: this.safeInvoiceDiscount,
          tax_amount: 0,
          paid_amount: paid,
          payment_method: this.paymentMethod,
          notes: this.notes || null,
          items: this.items.map((item) => ({
            product_variant_id: item.product_variant_id,
            unit_id: item.unit_id,
            quantity: Number(item.quantity),
            discount_per_item: Number(item.discount_per_item || 0),
          })),
        };

        const res = await api.post('/pos/transactions', payload);
        const completedSale = res.data.data;
        this.clearCart();
        return { success: true, data: completedSale };
      } catch (err) {
        const errors = err.response?.data?.errors;
        const firstError = errors ? Object.values(errors).flat()[0] : null;
        return {
          success: false,
          message: firstError || err.response?.data?.message || 'Gagal memproses transaksi POS.',
        };
      } finally {
        this.submitting = false;
      }
    },
  },
});
