<template>
   <div class="heat">
      <p class="heat-readout" aria-live="polite">
         <template v-if="active">
            <b>{{ WEEKDAYS[active.day] }}, {{ pad(active.hour) }}:00–{{ pad(active.hour + 1) }}:00</b>
            <span>{{ num(active.value) }} kishi</span>
         </template>
         <template v-else>
            <b>Eng gavjum: {{ WEEKDAYS[peak.day] }}, {{ pad(peak.hour) }}:00</b>
            <span>{{ num(peak.value) }} kishi · katakni bosing</span>
         </template>
      </p>

      <div class="heat-grid" role="grid" aria-label="Hafta kunlari va soatlar bo'yicha kirganlar">
         <template v-for="(row, day) in matrix" :key="day">
            <span class="heat-day" role="rowheader">{{ SHORT[day] }}</span>
            <button
               v-for="(value, hour) in row"
               :key="hour"
               type="button"
               class="heat-cell"
               :class="{ 'is-active': active?.day === day && active?.hour === hour }"
               :style="{ '--level': level(value) }"
               :aria-label="`${WEEKDAYS[day]}, ${pad(hour)}:00 — ${value} kishi`"
               @click="picked = { day, hour }"
               @mouseenter="hovered = { day, hour }"
               @mouseleave="hovered = null"
            />
         </template>
         <span />
         <span v-for="hour in 24" :key="`h${hour}`" class="heat-hour">{{ (hour - 1) % 6 === 0 ? hour - 1 : "" }}</span>
      </div>

      <p class="heat-scale" aria-hidden="true">
         <span>kam</span>
         <i v-for="step in 5" :key="step" :style="{ '--level': step / 5 }" />
         <span>ko'p</span>
      </p>
   </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";

/** Hafta kuni × soat: har katak — shu soatda kirgan odamlar (bitta rang, och → to'q) */
const props = defineProps<{ matrix: number[][] }>();

const WEEKDAYS = ["Dushanba", "Seshanba", "Chorshanba", "Payshanba", "Juma", "Shanba", "Yakshanba"];
const SHORT = ["Du", "Se", "Ch", "Pa", "Ju", "Sh", "Ya"];

const picked = ref<{ day: number; hour: number } | null>(null);
const hovered = ref<{ day: number; hour: number } | null>(null);

const max = computed(() => Math.max(1, ...props.matrix.flat()));
const level = (value: number) => (value ? 0.12 + (value / max.value) * 0.88 : 0);

const peak = computed(() => {
   let best = { day: 0, hour: 0, value: 0 };
   props.matrix.forEach((row, day) =>
      row.forEach((value, hour) => {
         if (value > best.value) best = { day, hour, value };
      }),
   );
   return best;
});

const active = computed(() => {
   const cell = hovered.value ?? picked.value;
   return cell ? { ...cell, value: props.matrix[cell.day]?.[cell.hour] ?? 0 } : null;
});

const pad = (value: number) => String(value % 24).padStart(2, "0");
const num = (value: number) => Number(value ?? 0).toLocaleString("ru-RU");
</script>

<style scoped>
.heat-readout {
   display: flex;
   min-height: 20px;
   flex-wrap: wrap;
   gap: 2px 10px;
   margin: 0 0 8px;
   color: var(--admin-muted);
   font-size: 12.5px;
   font-variant-numeric: tabular-nums;
}

.heat-readout b {
   color: var(--admin-ink);
   font-weight: 650;
}

.heat-grid {
   display: grid;
   grid-template-columns: 22px repeat(24, minmax(0, 1fr));
   gap: 2px;
   align-items: center;
}

.heat-day,
.heat-hour {
   color: var(--admin-muted);
   font-size: 10.5px;
   font-weight: 600;
   font-variant-numeric: tabular-nums;
}

.heat-hour {
   margin-top: 2px;
}

.heat-cell {
   aspect-ratio: 1;
   min-height: 10px;
   border: 0;
   border-radius: 3px;
   background: color-mix(in srgb, var(--chart-a) calc(var(--level) * 100%), var(--chart-track));
   padding: 0;
   cursor: pointer;
}

.heat-cell.is-active {
   outline: 2px solid var(--admin-ink);
   outline-offset: 1px;
}

.heat-scale {
   display: flex;
   align-items: center;
   justify-content: flex-end;
   gap: 3px;
   margin: 8px 0 0;
   color: var(--admin-muted);
   font-size: 11px;
}

.heat-scale span {
   margin: 0 3px;
}

.heat-scale i {
   width: 12px;
   height: 10px;
   border-radius: 2px;
   background: color-mix(in srgb, var(--chart-a) calc(var(--level) * 100%), var(--chart-track));
}
</style>
