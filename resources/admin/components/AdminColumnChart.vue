<template>
   <div class="chart">
      <!-- Tanlangan ustun (boshida — oxirgisi): sana va son. Bosish yoki sichqoncha — boshqa ustun -->
      <p class="chart-readout" aria-live="polite">
         <b>{{ num(total(active)) }}</b>
         <span>{{ unit }}, {{ active.label }}</span>
         <template v-if="series.length > 1">
            <span v-for="(item, index) in series" :key="item.label" class="chart-key">
               <i :style="{ background: item.color }" aria-hidden="true" />{{ item.label }} {{ num(active.values[index] ?? 0) }}
            </span>
         </template>
      </p>

      <div class="chart-plot" :style="{ gridTemplateColumns: `repeat(${rows.length}, minmax(0, 1fr))` }">
         <button
            v-for="(row, index) in rows"
            :key="row.key"
            type="button"
            class="chart-col"
            :class="{ 'is-active': index === activeIndex }"
            :aria-label="`${row.label}: ${num(total(row))} ${unit}`"
            :aria-pressed="index === activeIndex"
            @click="selected = index"
            @mouseenter="hovered = index"
            @mouseleave="hovered = null"
         >
            <span class="chart-track">
               <span class="chart-stack" :style="{ height: `${height(row)}%` }">
                  <span v-for="part in parts(row)" :key="part.color" class="chart-seg" :style="{ flexGrow: part.value, background: part.color }" />
               </span>
            </span>
            <span class="chart-label">{{ showLabel(index) ? row.short : "" }}</span>
         </button>
      </div>
   </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { num } from "@admin/modules/format";

/**
 * Kunlar bo'yicha ustunlar: bitta yoki ikki qatlamli (masalan "odamlar" + "AI").
 * Raqam har ustunda yozilmaydi — tepada tanlangan ustunniki turadi. Bosish sahifadagi kunni almashtirmaydi.
 */
type Row = { key: string; label: string; short: string; values: number[] };

const props = withDefaults(
   defineProps<{
      rows: Row[];
      series: { label: string; color: string }[];
      unit?: string;
      /** Boshida tanlangan ustun (key); berilmasa — oxirgisi */
      initial?: string;
   }>(),
   { unit: "kishi", initial: undefined },
);

const selected = ref<number | null>(null);
const hovered = ref<number | null>(null);
const initialIndex = computed(() => {
   const index = props.rows.findIndex((row) => row.key === props.initial);
   return index < 0 ? props.rows.length - 1 : index;
});
const activeIndex = computed(() => hovered.value ?? selected.value ?? initialIndex.value);
const active = computed(() => props.rows[activeIndex.value] ?? { key: "", label: "", short: "", values: [] });
// Boshqa kun yoki davr yuklansa — eski tanlov qolib ketmasin
watch(() => [props.initial, props.rows[0]?.key, props.rows.length], () => (selected.value = null));

const total = (row: Row) => row.values.reduce((sum, value) => sum + value, 0);
const max = computed(() => Math.max(1, ...props.rows.map(total)));
const height = (row: Row) => (total(row) ? Math.max(3, (total(row) / max.value) * 100) : 0);

const parts = (row: Row) =>
   props.series.map((item, index) => ({ color: item.color, value: row.values[index] ?? 0 })).filter((part) => part.value > 0);

// Ko'p ustunda har birining yozuvi sig'maydi: har 5-chisi va oxirgisi
const showLabel = (index: number) =>
   props.rows.length <= 14 || index === props.rows.length - 1 || (props.rows.length - 1 - index) % 5 === 0;
</script>

<style scoped>
.chart-readout {
   display: flex;
   min-height: 28px;
   flex-wrap: wrap;
   align-items: baseline;
   gap: 0 8px;
   margin: 0 0 12px;
   color: var(--z-muted-text);
   font-size: 13px;
   font-variant-numeric: tabular-nums;
}

.chart-readout b {
   color: var(--z-foreground);
   font-size: 18px;
   font-weight: 650;
}

.chart-key {
   display: inline-flex;
   align-items: center;
   gap: 6px;
   margin-left: 6px;
}

.chart-key i {
   width: 8px;
   height: 8px;
   border-radius: 2px;
}

.chart-plot {
   display: grid;
   height: 160px;
   gap: 2px;
}

.chart-col {
   display: flex;
   min-width: 0;
   flex-direction: column;
   align-items: center;
   border: 0;
   background: none;
   padding: 0;
   color: var(--z-muted-text);
}

.chart-track {
   display: flex;
   width: 100%;
   flex: 1;
   align-items: flex-end;
   justify-content: center;
   border-bottom: 1px solid var(--adm-line);
}

.chart-stack {
   display: flex;
   width: calc(100% - 4px);
   max-width: 24px;
   flex-direction: column-reverse;
   gap: 2px;
   opacity: 0.5;
   transition: height 0.25s ease, opacity 0.15s ease;
}

.chart-seg {
   min-height: 2px;
   flex-basis: 0;
}

/* Ustunning uchi yumaloq, asosi to'g'ri */
.chart-seg:last-child {
   border-top-left-radius: 4px;
   border-top-right-radius: 4px;
}

.chart-col.is-active .chart-stack,
.chart-col:hover .chart-stack {
   opacity: 1;
}

.chart-label {
   height: 24px;
   padding-top: 6px;
   font-size: 11px;
   font-variant-numeric: tabular-nums;
   white-space: nowrap;
}

.chart-col.is-active .chart-label {
   color: var(--z-foreground);
   font-weight: 600;
}
</style>
