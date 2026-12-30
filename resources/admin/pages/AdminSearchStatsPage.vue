<template>
   <AdminPage :error="error" :retry="load">
      <template #actions><AdminDateBar v-model="selection" ranges /></template>

      <AdminSkeleton v-if="loading && !stats" />
      <template v-else-if="stats">
         <AdminStats
            :loading="loading"
            :items="[
               { key: 'people', label: 'Qidirdi', value: stats.people, note: `kishi, ${num(stats.total)} marta` },
               { key: 'empty', label: 'Topa olmadi', value: stats.people_empty, note: 'kishi' },
               { key: 'watch', label: 'Kuzatuvda', value: saved?.summary.people ?? 0, note: 'kishi, hozir' },
            ]"
         />

         <AdminColumnChart
            v-if="stats.daily.length > 1"
            :rows="dailyRows"
            :series="[{ label: 'Qidirganlar', color: 'var(--chart-a)' }]"
            :class="{ 'is-loading': loading }"
         />

         <AdminTabs :model-value="filters.tab" :tabs="TABS" @update:model-value="(tab) => set({ tab })" />

         <!-- Talab bor, e'lon yo'q -->
         <AdminRankList v-if="filters.tab === 'not_found'" :rows="queryRows(stats.not_found)" empty="Hamma qidiruv natija bergan." :limit="15" />
         <AdminRankList v-else-if="filters.tab === 'top'" :rows="queryRows(stats.top)" empty="Hech kim qidirmagan." :limit="15" />

         <!-- Kim nima qidirdi: bosilsa so'zlari -->
         <template v-else-if="filters.tab === 'people'">
            <section class="adm-section">
               <p v-if="!stats.searchers.length" class="adm-empty">Hech kim qidirmagan.</p>
               <ul v-else class="adm-list">
                  <li v-for="row in visibleSearchers" :key="row.visitor">
                     <button type="button" class="adm-row" @click="openSearcher = row">
                        <span class="adm-row-main">
                           <span class="adm-row-title">{{ row.user?.name ?? "Mehmon" }}</span>
                           <span class="adm-row-meta">{{ row.recent.map((item) => item.query).join(", ") }}</span>
                        </span>
                        <span class="adm-row-end">{{ timeAgo(row.last_at) }}</span>
                     </button>
                  </li>
               </ul>
               <!-- Mehmonlar ismsiz — ro'yxatni to'ldirmasin -->
               <button v-if="guests.length" type="button" class="adm-link" @click="showGuests = !showGuests">
                  {{ showGuests ? "Mehmonlarni yashirish" : `Yana ${guests.length} mehmon` }}
               </button>
            </section>

            <section v-if="stats.ad_like.length" class="adm-section">
               <header class="adm-section-head"><h2>Qidiruvga e'lon yozganlar</h2></header>
               <p class="adm-note">E'lon joylash o'rniga matnni qidiruvga yozgan. Ilova ularga e'lon joylashni taklif qiladi.</p>
               <ul class="adm-list">
                  <li v-for="row in stats.ad_like" :key="`${row.visitor}-${row.query}`">
                     <component
                        :is="row.user ? 'button' : 'div'"
                        :type="row.user ? 'button' : undefined"
                        class="adm-row"
                        @click="row.user && openJourney(row.user.id, row.at)"
                     >
                        <span class="adm-row-main">
                           <span class="adm-row-title is-wrap">{{ row.query }}</span>
                           <span class="adm-row-meta">{{ joinParts(row.user?.name ?? "Mehmon", timeAgo(row.at), row.posted_after && "keyin joyladi") }}</span>
                        </span>
                     </component>
                  </li>
               </ul>
            </section>
         </template>

         <!-- Kuzatuv: kim nimani kutyapti (hozirgi holat, sanaga bog'liq emas) -->
         <AdminSkeleton v-else-if="!saved" />
         <template v-else>
            <section class="adm-section">
               <header class="adm-section-head"><h2>Nimani kutishyapti</h2></header>
               <AdminRankList
                  :rows="saved.top.map((row) => ({ label: row.query, value: row.people, detail: `${row.people} kishi` }))"
                  empty="Hali hech kim kuzatuvga qo'ymagan."
               />
            </section>
            <section v-if="saved.people.length" class="adm-section">
               <header class="adm-section-head"><h2>Kimlar</h2></header>
               <p class="adm-note">
                  Oxirgi 7 kunda {{ num(saved.summary.notified_week) }} ta xabar bordi.<template v-if="saved.summary.unreachable">
                     {{ saved.summary.unreachable }} kishiga bot yoza olmaydi.</template
                  >
               </p>
               <ul class="adm-list">
                  <li v-for="person in saved.people" :key="person.user.id">
                     <button type="button" class="adm-row" @click="openJourney(person.user.id, null)">
                        <span class="adm-row-main">
                           <span class="adm-row-title">{{ person.user.name }}</span>
                           <span class="adm-row-meta is-wrap">
                              {{ person.items.map((item) => (item.is_paused ? `${item.label} (pauzada)` : item.label)).join(", ") }}
                           </span>
                        </span>
                        <span v-if="!person.reachable" class="adm-mark">Bot yoza olmaydi</span>
                     </button>
                  </li>
               </ul>
            </section>
         </template>
      </template>

      <AdminSheet
         :open="openSearcher !== null"
         :title="openSearcher?.user?.name ?? 'Mehmon'"
         :subtitle="openSearcher ? `${openSearcher.queries} xil so'z, oxirgisi ${timeAgo(openSearcher.last_at)}` : ''"
         @close="openSearcher = null"
      >
         <template v-if="openSearcher">
            <ul class="adm-list">
               <li v-for="item in openSearcher.recent" :key="item.query" class="adm-row">
                  <span class="adm-row-main"><span class="adm-row-title is-wrap">{{ item.query }}</span></span>
                  <span v-if="!item.found" class="adm-mark is-warning">Topilmadi</span>
               </li>
            </ul>
            <p v-if="!openSearcher.user" class="adm-note">Mehmon ro'yxatdan o'tmagan, ismi noma'lum.</p>
         </template>
         <template v-if="openSearcher?.user" #actions>
            <BaseButton severity="secondary" @click="openJourney(openSearcher.user.id, openSearcher.last_at)">Ilovada nima qilgani</BaseButton>
         </template>
      </AdminSheet>
      <AdminUserJourney :user-id="journey?.userId ?? null" :date="journey?.date" @close="journey = null" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import AdminColumnChart from "@admin/components/AdminColumnChart.vue";
import AdminDateBar from "@admin/components/AdminDateBar.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminRankList from "@admin/components/AdminRankList.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminStats from "@admin/components/AdminStats.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminUserJourney from "@admin/components/AdminUserJourney.vue";
import AdminRepo, { type SavedSearchStats, type SearchQueryRow, type SearchStats, type SearcherRow } from "@admin/entities/AdminRepo";
import { dayOfMonth, longLabel, toKey } from "@admin/modules/dates";
import { joinParts, num } from "@admin/modules/format";
import { useDateSelection } from "@admin/modules/useDateSelection";
import { useUrlFilters } from "@admin/modules/useUrlFilters";
import BaseButton from "@shared/ui/BaseButton.vue";
import { timeAgo } from "@shared/modules/formatters";

const TABS = [
   { value: "not_found", label: "Topilmadi" },
   { value: "top", label: "Ko'p qidirilgan" },
   { value: "people", label: "Odamlar" },
   { value: "watch", label: "Kuzatuv" },
];
const { filters, set } = useUrlFilters({ tab: "not_found" }, { tab: (value) => TABS.some((tab) => tab.value === value) });

// Standart: oxirgi 7 kun (qidiruvlar bir kunda kam bo'ladi); istalgan kunni ham tanlash mumkin
const { selection, params } = useDateSelection({ date: null, days: 7 });
const stats = ref<SearchStats | null>(null);
const saved = ref<SavedSearchStats | null>(null);
const loading = ref(true);
const error = ref("");

const queryRows = (rows: SearchQueryRow[]) =>
   rows.map((row) => ({ label: row.query, value: row.people, detail: `${num(row.people)} kishi, ${num(row.searches)} marta` }));

const dailyRows = computed(() =>
   (stats.value?.daily ?? []).map((row) => ({
      key: row.date,
      label: longLabel(row.date).toLowerCase(),
      short: String(dayOfMonth(row.date)),
      values: [row.people],
   })),
);

const showGuests = ref(false);
const guests = computed(() => (stats.value?.searchers ?? []).filter((row) => !row.user));
const visibleSearchers = computed(() => [
   ...(stats.value?.searchers ?? []).filter((row) => row.user),
   ...(showGuests.value ? guests.value : []),
]);
const openSearcher = ref<SearcherRow | null>(null);

// Ilovada nima qilgani: qidirgan kuni
const journey = ref<{ userId: number; date: string | null } | null>(null);
function openJourney(userId: number, at: string | null) {
   openSearcher.value = null;
   journey.value = { userId, date: at ? toKey(new Date(at)) : null };
}

async function load() {
   loading.value = true;
   error.value = "";
   try {
      stats.value = (await AdminRepo.searchStats(params())).data;
   } catch (exception) {
      console.error("Qidiruv statistikasi yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}

watch(selection, load);
onMounted(() => {
   load();
   // Kuzatuvlar sanaga bog'liq emas — bir marta
   AdminRepo.savedSearches()
      .then(({ data }) => (saved.value = data))
      .catch((exception) => console.error("Kuzatuvlar yuklanmadi.", exception));
});
</script>
