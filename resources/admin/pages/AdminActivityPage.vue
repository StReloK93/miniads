<template>
   <AdminPage :error="error" :retry="load">
      <template #actions><AdminDateBar v-model="selection" ranges /></template>

      <AdminSkeleton v-if="loading && !stats" />
      <template v-else-if="stats">
         <AdminStats
            :loading="loading"
            :items="[
               { key: 'visitors', label: days === 1 ? 'Kirganlar' : 'Kuniga o\'rtacha', value: days === 1 ? stats.summary.visitors : stats.summary.avg_daily, note: 'kishi' },
               { key: 'views', label: 'E\'lon ko\'rildi', value: stats.summary.product_views, note: 'marta' },
               { key: 'contacts', label: 'Bog\'landi', value: stats.summary.contact_people, note: `kishi, ${num(stats.contacts.phone)} qo'ng'iroq` },
               { key: 'favorites', label: 'Sevimliga', value: stats.summary.favorites, note: 'marta' },
            ]"
         />

         <section v-if="audience" class="adm-section">
            <header class="adm-section-head"><h2>Oxirgi 30 kun</h2><span>ro'yxatdan o'tganlar</span></header>
            <AdminColumnChart :rows="dailyRows" :series="DAILY_SERIES" />
         </section>

         <div class="adm-cols-2">
            <section class="adm-section">
               <header class="adm-section-head"><h2>Qayerdan kelishdi</h2></header>
               <AdminRankList :rows="rows(stats.sources, sourceLabel)" empty="Hali ma'lumot yo'q." />
            </section>
            <section class="adm-section">
               <header class="adm-section-head"><h2>Ko'p ko'rilgan e'lonlar</h2></header>
               <AdminRankList :rows="rows(stats.products)" empty="Hali e'lon ko'rilmagan." />
            </section>
         </div>

         <section v-if="heatmap" class="adm-section">
            <header class="adm-section-head"><h2>Qaysi soatda kirishadi</h2><span>oxirgi {{ HEATMAP_DAYS }} kun</span></header>
            <AdminHeatmap :matrix="heatmap" />
         </section>

         <div>
            <AdminFold v-if="audience" title="Odamlar necha kun kirgan" :value="returnedShare">
               <AdminRankList :rows="frequencyRows" empty="Hali ma'lumot yo'q." />
            </AdminFold>
            <AdminFold title="Ilovaning qaysi sahifalari" :value="topLabel(stats.pages, pageLabel)">
               <AdminRankList :rows="rows(stats.pages, pageLabel)" empty="Hali ma'lumot yo'q." />
            </AdminFold>
            <AdminFold title="Qurilma" :value="topLabel(stats.clients, clientLabel)">
               <AdminRankList :rows="rows(stats.clients, clientLabel)" empty="Hali ma'lumot yo'q." />
            </AdminFold>
            <AdminFold title="Til" :value="topLabel(stats.locales, localeLabel)">
               <AdminRankList :rows="rows(stats.locales, localeLabel)" empty="Hali ma'lumot yo'q." />
            </AdminFold>
         </div>
      </template>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import AdminColumnChart from "@admin/components/AdminColumnChart.vue";
import AdminDateBar from "@admin/components/AdminDateBar.vue";
import AdminFold from "@admin/components/AdminFold.vue";
import AdminHeatmap from "@admin/components/AdminHeatmap.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminRankList from "@admin/components/AdminRankList.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminStats from "@admin/components/AdminStats.vue";
import AdminRepo, { type ActivityGroup, type ActivityStats, type AudienceStats } from "@admin/entities/AdminRepo";
import { pageLabel, sourceLabel } from "@admin/modules/activityLabels";
import { dayOfMonth, longLabel, todayKey } from "@admin/modules/dates";
import { num, percent } from "@admin/modules/format";
import { useDateSelection } from "@admin/modules/useDateSelection";

const HEATMAP_DAYS = 14;
const DAILY_SERIES = [
   { label: "Qaytgan", color: "var(--chart-a)" },
   { label: "Yangi", color: "var(--chart-b)" },
];
const CLIENTS: Record<string, string> = { telegram: "Telegram", browser: "Brauzer" };
const LOCALES: Record<string, string> = { uz: "O'zbekcha", ru: "Ruscha", en: "Inglizcha" };
const clientLabel = (ref: string) => CLIENTS[ref] ?? ref;
const localeLabel = (ref: string) => LOCALES[ref] ?? ref;

const { selection, params } = useDateSelection({ date: todayKey(), days: null });
const days = computed(() => (selection.value.date ? 1 : (selection.value.days ?? 7)));

const stats = ref<ActivityStats | null>(null);
const audience = ref<AudienceStats | null>(null);
const heatmap = ref<number[][] | null>(null);
const loading = ref(true);
const error = ref("");

async function load() {
   loading.value = true;
   error.value = "";
   try {
      stats.value = (await AdminRepo.activity(params())).data;
   } catch (exception) {
      console.error("Kirganlar yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}

/** Tanlangan kunga bog'liq emas — bir marta yuklanadi; bo'lmasa sahifaning qolgani ishlayveradi */
function loadBackground() {
   AdminRepo.audience()
      .then(({ data }) => (audience.value = data))
      .catch((exception) => console.error("30 kunlik grafik yuklanmadi.", exception));
   AdminRepo.process(HEATMAP_DAYS)
      .then(({ data }) => (heatmap.value = data.heatmap))
      .catch((exception) => console.error("Soatlar yuklanmadi.", exception));
}

const nameOf = (group: ActivityGroup, label?: (ref: string) => string) =>
   group.label ?? (label ? label(group.ref ?? "") : group.ref) ?? "Noma'lum";

const rows = (groups: ActivityGroup[], label?: (ref: string) => string) =>
   groups.map((group) => ({ label: nameOf(group, label), value: group.hits, detail: `${num(group.hits)} marta, ${num(group.users)} kishi` }));

const topLabel = (groups: ActivityGroup[], label: (ref: string) => string) => (groups.length ? nameOf(groups[0], label) : "");

const dailyRows = computed(() =>
   (audience.value?.daily ?? []).map((row) => ({
      key: row.date,
      label: longLabel(row.date).toLowerCase(),
      short: String(dayOfMonth(row.date)),
      values: [row.returning, row.new],
   })),
);

const frequencyRows = computed(() =>
   (audience.value?.frequency ?? []).map((row) => ({
      label: row.label,
      value: row.value,
      detail: `${num(row.value)} kishi, ${percent(row.value, audience.value?.summary.users ?? 0)}`,
   })),
);
/** Bir kundan ko'p kirganlar ulushi: birinchi qatordan (1 kun) boshqalari */
const returnedShare = computed(() => {
   const counts = (audience.value?.frequency ?? []).map((row) => row.value);
   const total = counts.reduce((sum, value) => sum + value, 0);
   return total ? `${percent(total - counts[0], total)} qaytib kelgan` : "";
});

watch(selection, load);
onMounted(() => {
   load();
   loadBackground();
});
</script>
