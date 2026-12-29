<template>
  <div class="apex-chart-wrapper">
    <div v-if="unavailable" class="text-center py-4 text-muted fs-13">
      Grafik ApexCharts belum tersedia.
    </div>
    <div ref="chartEl"></div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps({
  type: {
    type: String,
    default: 'area',
  },
  height: {
    type: [Number, String],
    default: 290,
  },
  series: {
    type: Array,
    required: true,
  },
  options: {
    type: Object,
    default: () => ({}),
  },
});

const chartEl = ref(null);
const unavailable = ref(false);
let chartInstance = null;

function buildConfig() {
  return {
    ...props.options,
    chart: {
      type: props.type,
      height: props.height,
      toolbar: { show: false },
      fontFamily: 'inherit',
      ...(props.options?.chart || {}),
    },
    series: props.series,
  };
}

function renderChart() {
  if (!chartEl.value) return;
  if (typeof window.ApexCharts === 'undefined') {
    unavailable.value = true;
    return;
  }

  unavailable.value = false;
  if (chartInstance) {
    chartInstance.destroy();
    chartInstance = null;
  }

  chartInstance = new window.ApexCharts(chartEl.value, buildConfig());
  chartInstance.render();
}

watch(
  () => [props.series, props.options, props.type],
  () => {
    if (!chartInstance) {
      renderChart();
      return;
    }
    chartInstance.updateOptions({
      ...props.options,
      chart: {
        type: props.type,
        height: props.height,
        toolbar: { show: false },
        fontFamily: 'inherit',
        ...(props.options?.chart || {}),
      },
    });
    chartInstance.updateSeries(props.series);
  },
  { deep: true }
);

onMounted(() => {
  renderChart();
});

onBeforeUnmount(() => {
  if (chartInstance) {
    chartInstance.destroy();
    chartInstance = null;
  }
});
</script>
