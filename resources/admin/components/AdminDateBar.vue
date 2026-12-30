<template>
   <div class="datebar">
      <button v-if="modelValue.date" type="button" class="adm-icon-btn" aria-label="Oldingi kun" @click="step(-1)">
         <ChevronLeft class="size-5" />
      </button>
      <button
         type="button"
         :class="iconOnly ? 'adm-icon-btn' : 'datebar-current'"
         :aria-label="`Kunni tanlash: ${label}`"
         :aria-expanded="open"
         @click="openCalendar"
      >
         <CalendarDays class="size-5" aria-hidden="true" />
         <template v-if="!iconOnly">{{ label }}</template>
      </button>
      <button
         v-if="modelValue.date"
         type="button"
         class="adm-icon-btn"
         aria-label="Keyingi kun"
         :disabled="modelValue.date >= today"
         @click="step(1)"
      >
         <ChevronRight class="size-5" />
      </button>

      <AdminSheet :open="open" title="Kunni tanlang" @close="open = false">
         <!-- Tez tanlash -->
         <div class="adm-options">
            <button
               v-for="chip in chips"
               :key="chip.label"
               type="button"
               class="adm-option"
               :class="{ 'is-active': chip.active }"
               @click="choose(chip.value)"
            >
               {{ chip.label }}
            </button>
         </div>

         <div>
            <div class="cal-head">
               <button type="button" class="adm-icon-btn" aria-label="Oldingi oy" @click="shiftMonth(-1)">
                  <ChevronLeft class="size-5" />
               </button>
               <b>{{ monthTitle }}</b>
               <button type="button" class="adm-icon-btn" aria-label="Keyingi oy" :disabled="isCurrentMonth" @click="shiftMonth(1)">
                  <ChevronRight class="size-5" />
               </button>
            </div>

            <div class="cal-grid" role="grid" :aria-label="monthTitle">
               <span v-for="name in WEEKDAYS" :key="name" class="cal-weekday" role="columnheader">{{ name }}</span>
               <template v-for="cell in cells" :key="cell.key">
                  <span v-if="!cell.day" />
                  <button
                     v-else
                     type="button"
                     class="cal-day"
                     :class="{ 'is-today': cell.key === today, 'is-selected': cell.key === modelValue.date }"
                     :disabled="cell.key > today"
                     :aria-label="longLabel(cell.key)"
                     :aria-pressed="cell.key === modelValue.date"
                     @click="choose({ date: cell.key, days: null })"
                  >
                     {{ cell.day }}
                  </button>
               </template>
            </div>
         </div>
      </AdminSheet>
   </div>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { CalendarDays, ChevronLeft, ChevronRight } from "lucide-vue-next";
import AdminSheet from "@admin/components/AdminSheet.vue";
import { fromKey, longLabel, relativeLabel, shiftKey, toKey, todayKey } from "@admin/modules/dates";

/** Tanlov: bitta kun (date) yoki oxirgi N kun (days) */
export type DateSelection = { date: string | null; days: number | null };

const props = defineProps<{
   modelValue: DateSelection;
   /** "7 kun" / "30 kun" tanlovi (bosh sahifada faqat bitta kun) */
   ranges?: boolean;
   /** Sana sahifa sarlavhasida yozilgan bo'lsa — faqat belgi */
   iconOnly?: boolean;
}>();
const emit = defineEmits<{ (e: "update:modelValue", value: DateSelection): void }>();

const MONTHS = ["Yanvar", "Fevral", "Mart", "Aprel", "May", "Iyun", "Iyul", "Avgust", "Sentabr", "Oktabr", "Noyabr", "Dekabr"];
const WEEKDAYS = ["Du", "Se", "Ch", "Pa", "Ju", "Sh", "Ya"];

const today = todayKey();
const yesterday = shiftKey(today, -1);
const open = ref(false);

// Ko'rsatilayotgan oy (kalendar ochilganda — tanlangan kunning oyi)
const view = ref({ year: 0, month: 0 });

const label = computed(() => {
   const { date, days } = props.modelValue;
   return date ? relativeLabel(date) : `${days} kun`;
});

const chips = computed(() => {
   const { date, days } = props.modelValue;
   const list: { label: string; value: DateSelection; active: boolean }[] = [
      { label: "Bugun", value: { date: today, days: null }, active: date === today },
      { label: "Kecha", value: { date: yesterday, days: null }, active: date === yesterday },
   ];
   if (props.ranges) {
      list.push(
         { label: "7 kun", value: { date: null, days: 7 }, active: !date && days === 7 },
         { label: "30 kun", value: { date: null, days: 30 }, active: !date && days === 30 },
      );
   }
   return list;
});

const monthTitle = computed(() => `${MONTHS[view.value.month]} ${view.value.year}`);
const isCurrentMonth = computed(() => {
   const now = new Date();
   return view.value.year === now.getFullYear() && view.value.month === now.getMonth();
});

/** Oy katakchalari: dushanbadan boshlanadi, oldingi bo'sh joylar bilan */
const cells = computed(() => {
   const { year, month } = view.value;
   const first = new Date(year, month, 1);
   const offset = (first.getDay() + 6) % 7;
   const total = new Date(year, month + 1, 0).getDate();
   const list: { key: string; day: number | null }[] = [];
   for (let i = 0; i < offset; i++) list.push({ key: `empty-${i}`, day: null });
   for (let day = 1; day <= total; day++) list.push({ key: toKey(new Date(year, month, day)), day });
   return list;
});

function openCalendar() {
   const base = fromKey(props.modelValue.date ?? today);
   view.value = { year: base.getFullYear(), month: base.getMonth() };
   open.value = true;
}

function shiftMonth(direction: number) {
   const date = new Date(view.value.year, view.value.month + direction, 1);
   view.value = { year: date.getFullYear(), month: date.getMonth() };
}

function choose(value: DateSelection) {
   emit("update:modelValue", value);
   open.value = false;
}

function step(direction: number) {
   if (!props.modelValue.date) return;
   const next = shiftKey(props.modelValue.date, direction);
   if (next <= today) emit("update:modelValue", { date: next, days: null });
}
</script>

<style scoped>
.datebar {
   display: flex;
   align-items: center;
   margin-right: -10px;
}

.datebar-current {
   display: inline-flex;
   height: 44px;
   align-items: center;
   gap: 8px;
   border: 0;
   border-radius: 12px;
   background: var(--adm-soft);
   padding: 0 14px;
   color: var(--z-foreground);
   font-size: 14px;
   font-weight: 500;
   white-space: nowrap;
}

.datebar-current svg {
   color: var(--z-muted-text);
}

/* Davr tanlanganda strelkalar yo'q — tugma o'ng chetga tekis tursin */
.datebar-current:only-of-type {
   margin-right: 10px;
}

.cal-head {
   display: flex;
   align-items: center;
   justify-content: space-between;
   font-size: 15px;
}

.cal-head b {
   font-weight: 600;
}

.cal-grid {
   display: grid;
   grid-template-columns: repeat(7, minmax(0, 1fr));
   gap: 2px;
}

.cal-weekday {
   padding: 6px 0;
   color: var(--z-muted-text);
   font-size: 12px;
   text-align: center;
}

.cal-day {
   height: 44px;
   border: 0;
   border-radius: 10px;
   background: none;
   color: var(--z-foreground);
   font-size: 14px;
   font-variant-numeric: tabular-nums;
}

.cal-day:hover:not(:disabled) {
   background: var(--adm-soft);
}

.cal-day.is-today {
   font-weight: 700;
   box-shadow: inset 0 0 0 1px var(--z-border);
}

.cal-day.is-selected {
   background: var(--z-primary);
   color: var(--z-primary-foreground);
   font-weight: 600;
}

.cal-day:disabled {
   color: var(--z-muted-text);
   opacity: 0.45;
}
</style>
