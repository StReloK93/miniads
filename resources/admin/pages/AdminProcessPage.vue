<template>
   <AdminPage :error="error" :retry="load">
      <AdminTabs :model-value="filters.days" :tabs="PERIODS" @update:model-value="(days) => set({ days })" />

      <AdminSkeleton v-if="loading && !process" />
      <template v-else-if="process">
         <p class="adm-lead" :class="{ 'is-loading': loading }">{{ story }}</p>

         <div class="adm-cols-2" :class="{ 'is-loading': loading }">
            <section class="adm-section">
               <header class="adm-section-head"><h2>Xaridor</h2></header>
               <AdminRankList :rows="buyerRows" empty="Hech kim kirmagan." />
            </section>
            <section class="adm-section">
               <header class="adm-section-head"><h2>Sotuvchi</h2></header>
               <AdminRankList :rows="sellerRows" empty="Hech kim e'lon qo'yishni boshlamagan." />
            </section>
         </div>

         <!-- Bosilsa — o'sha kuni ilovada nima qilgani -->
         <section class="adm-section">
            <header class="adm-section-head">
               <h2>E'lon qo'ya olmaganlar</h2>
               <span v-if="struggles.length">{{ struggles.length }} kishi</span>
            </header>
            <ul v-if="struggles.length" class="adm-list">
               <li v-for="row in struggles" :key="`${row.user_id}-${row.date}`">
                  <button type="button" class="adm-row" @click="journey = { userId: row.user_id, date: row.date }">
                     <span class="adm-row-main">
                        <span class="adm-row-title">{{ row.name }}</span>
                        <span class="adm-row-meta is-wrap">{{ struggleText(row) }}</span>
                     </span>
                     <span class="adm-row-end">{{ relativeLabel(row.date) }}</span>
                  </button>
               </li>
            </ul>
            <p v-else class="adm-empty">Muammo bo'lmagan.</p>
         </section>
      </template>

      <AdminUserJourney :user-id="journey?.userId ?? null" :date="journey?.date" @close="journey = null" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminRankList from "@admin/components/AdminRankList.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminUserJourney from "@admin/components/AdminUserJourney.vue";
import AdminRepo, { type ActivityStats, type ProcessStats, type Struggle } from "@admin/entities/AdminRepo";
import { failedFieldsLabel } from "@admin/modules/activityLabels";
import { relativeLabel, todayKey } from "@admin/modules/dates";
import { num, percent } from "@admin/modules/format";
import { useUrlFilters } from "@admin/modules/useUrlFilters";

const PERIODS = [
   { value: "1", label: "Bugun" },
   { value: "7", label: "7 kun" },
   { value: "14", label: "14 kun" },
];
const { filters, set } = useUrlFilters({ days: "7" }, { days: (value) => PERIODS.some((period) => period.value === value) });

const process = ref<ProcessStats | null>(null);
const activity = ref<ActivityStats | null>(null);
const loading = ref(true);
const error = ref("");
const journey = ref<{ userId: number; date: string } | null>(null);
const struggles = computed(() => activity.value?.struggles ?? []);

async function load() {
   loading.value = true;
   error.value = "";
   const period = Number(filters.value.days);
   try {
      const [steps, details] = await Promise.all([
         AdminRepo.process(period),
         // Batafsil yozuvlar baribir oxirgi 14 kun saqlanadi — 30 kunlik so'rov o'sha 14 kunni beradi
         AdminRepo.activity(period === 1 ? { date: todayKey() } : { days: period === 14 ? 30 : period }),
      ]);
      process.value = steps.data;
      activity.value = details.data;
   } catch (exception) {
      console.error("Qadamlar yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}
watch(filters, load);
onMounted(load);

const stage = (label: string, value: number, base: number) => ({ label, value, detail: `${num(value)} kishi, ${percent(value, base)}` });

const buyerRows = computed(() => {
   const f = process.value?.funnel;
   if (!f?.visited) return [];
   return [
      stage("Ilovaga kirdi", f.visited, f.visited),
      stage("E'lon ochib ko'rdi", f.viewed, f.visited),
      stage("Qidirdi", f.searched, f.visited),
      stage("Sotuvchiga bog'landi", f.contacted, f.visited),
      stage("Sevimliga qo'shdi", f.favorited, f.visited),
      stage("Kuzatuvga qo'ydi", f.watched, f.visited),
   ];
});
const sellerRows = computed(() => {
   const f = process.value?.funnel;
   if (!f?.create_started) return [];
   return [stage("E'lon qo'yishni boshladi", f.create_started, f.create_started), stage("Joyladi", f.created, f.create_started)];
});

/** Hammasi bir-ikki jumlada */
const story = computed(() => {
   const data = process.value;
   if (!data) return "";
   const f = data.funnel;
   const period = data.days === 1 ? "Bugun" : `Oxirgi ${data.days} kunda`;
   if (!f.visited) return `${period} hech kim kirmagan.`;
   const parts = [`${period} ${num(f.visited)} kishi kirdi, ${num(f.contacted)} tasi sotuvchiga qo'ng'iroq qildi yoki yozdi.`];
   if (f.create_started) parts.push(`${num(f.create_started)} kishi e'lon qo'yishni boshladi, ${num(f.created)} tasi joyladi.`);
   return parts.join(" ");
});

function struggleText(row: Struggle) {
   const parts: string[] = [];
   if (row.failed.length) parts.push(`Forma o'tmadi: ${row.failed.map(failedFieldsLabel).join(", ")}`);
   if (row.started && !row.created) parts.push("Formani ochib, joylamagan");
   if (row.errors.length) parts.push(`Xato: ${row.errors.join(", ")}`);
   return parts.join(". ");
}
</script>
