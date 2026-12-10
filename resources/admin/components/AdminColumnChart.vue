<template>
   <div class="col-chart">
      <!-- Tanlangan ustun (standart — oxirgisi): sana va qiymatlar. Bosish/hover — boshqa ustun -->
      <p class="col-chart-readout" aria-live="polite">
         <b>{{ active.label }}</b>
         <template v-if="series.length > 1">
            <span v-for="(item, index) in series" :key="item.label">
               <i :style="{ background: item.color }" aria-hidden="true" />{{ item.label }} {{ num(active.values[index] ?? 0) }}
            </span>
            <span class="col-chart-total">jami {{ num(total(active)) }} {{ unit }}</span>
         </template>
         <span v-else class="col-chart-total">{{ num(total(active)) }} {{ unit }}</span>
      </p>

      <div class="col-chart-plot" :style="{ gridTemplateColumns: `repeat(${rows.length}, minmax(0, 1fr))` }">
         <button
            v-for="(row, index) in rows"
            :key="row.key"
            type="button"
            class="col-chart-bar"
            :class="{ 'is-active': index === activeIndex }"
            :aria-label="`${row.label}: ${num(total(row))} ${unit}`"
            :aria-pressed="index === activeIndex"
            @click="selected = index"
            @mouseenter="hovered = index"
            @mouseleave="hovered = null"
         >
            <span class="col-chart-track">
               <span class="col-chart-stack" :style="{ height: `${height(row)}%` }">
                  <span
                     v-for="(value, seriesIndex) in row.values"
                     v-show="value > 0"
                     :key="seriesIndex"
                     class="col-chart-seg"
                     :style="{ flexGrow: value, background: series[seriesIndex]?.color }"
                  />
               </span>
            </span>
            <span class="col-chart-label">{{ showLabel(index) ? row.short : "" }}</span>
         </button>
      </div>

      <p v-if="series.length > 1" class="adm-legend">
         <span v-for="item in series" :key="item.label"><i :style="{ background: item.color }" />{{ item.label }}</span>
      </p>
   </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";

/**
 * Kunlar bo'yicha ustunli grafik: bitta yoki ikki qatlamli (masalan "yangi" + "qaytgan").
 * Raqamlar har ustunda yozilmaydi — tepada tanlangan ustunning qiymati ko'rinadi (bosish yoki sichqoncha bilan).
 */
type Row = { key: string; label: string; short: string; values: number[] };

const props = withDefaults(
   defineProps<{
      rows: Row[];
      series: { label: string; color: string }[];
      unit?: string;
   }>(),
   { unit: "kishi" },
);

const selected = ref<number | null>(null);
const hovered = ref<number | null>(null);
const activeIndex = computed(() => hovered.value ?? selected.value ?? props.rows.length - 1);
const active = computed(() => props.rows[activeIndex.value] ?? { key: "", label: "—", short: "", values: [] });

const total = (row: Row) => row.values.reduce((sum, value) => sum + value, 0);
const max = computed(() => Math.max(1, ...props.rows.map(total)));
const height = (row: Row) => (total(row) ? Math.max(4, (total(row) / max.value) * 100) : 0);

// Ko'p ustunda har birining yozuvi sig'maydi: har 5-chisi va oxirgisi
const showLabel = (index: number) =>
   props.rows.length <= 14 || index === props.rows.length - 1 || (props.rows.length - 1 - index) % 5 === 0;

const num = (value: number) => Number(value ?? 0).toLocaleString("ru-RU");
</script>

<style scoped>
.col-chart-readout {
   display: flex;
   min-height: 20px;
   flex-wrap: wrap;
   align-items: center;
   gap: 2px 12px;
   margin: 0 0 8px;
   color: var(--admin-muted);
   font-size: 12.5px;
   font-variant-numeric: tabular-nums;
}

.col-chart-readout b {
   color: var(--admin-ink);
   font-weight: 650;
}

.col-chart-readout span {
   display: inline-flex;
   align-items: center;
   gap: 5px;
}

.col-chart-readout i {
   width: 8px;
   height: 8px;
   border-radius: 2px;
}

.col-chart-total {
   color: var(--admin-ink);
   font-weight: 650;
}

.col-chart-plot {
   display: grid;
   gap: 3px;
   height: 132px;
}

.col-chart-bar {
   display: flex;
   min-width: 0;
   flex-direction: column;
   align-items: center;
   gap: 4px;
   border: 0;
   background: transparent;
   padding: 0;
   color: var(--admin-muted);
   font: inherit;
   cursor: pointer;
}

.col-chart-track {
   display: flex;
   width: 100%;
   max-width: 22px;
   flex: 1;
   align-items: flex-end;
}

.col-chart-stack {
   display: flex;
   width: 100%;
   flex-direction: column-reverse;
   gap: 2px;
   opacity: 0.7;
   transition: height 0.3s ease, opacity 0.15s ease;
}

.col-chart-seg {
   min-height: 2px;
   flex-basis: 0;
   border-radius: 2px;
}

/* Ma'lumot uchi — yumaloq (4px), asos — to'g'ri */
.col-chart-stack .col-chart-seg:last-child {
   border-top-left-radius: 4px;
   border-top-right-radius: 4px;
}

.col-chart-bar.is-active .col-chart-stack,
.col-chart-bar:hover .col-chart-stack {
   opacity: 1;
}

.col-chart-label {
   height: 16px;
   font-size: 10.5px;
   font-weight: 600;
   font-variant-numeric: tabular-nums;
   white-space: nowrap;
}

.col-chart-bar.is-active .col-chart-label {
   color: var(--admin-ink);
}

@media (prefers-reduced-motion: reduce) {
   .col-chart-stack {
      transition: none;
   }
}
</style>
