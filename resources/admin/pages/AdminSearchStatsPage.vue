<template>
   <section class="admin-page">
      <AdminUserJourney :user-id="journey?.userId ?? null" :date="journey?.date" @close="journey = null" />
      <header class="admin-page-heading">
         <div>
            <h1>Qidiruvlar</h1>
            <p class="admin-muted">Necha kishi qidirdi, kim nimani yozdi, nima topilmadi. Bir odam 10 ta so'z yozsa ham — 1 kishi.</p>
         </div>
      </header>
      <AdminDateBar v-model="selection" ranges />

      <p v-if="error" class="admin-alert admin-alert-error">{{ error }}</p>
      <div v-if="loading && !stats" class="admin-panel admin-loading">Statistika yuklanmoqda…</div>

      <template v-else-if="stats">
         <!-- Kartani bosish — o'sha ro'yxat -->
         <div class="admin-stats-grid is-four">
            <button type="button" class="admin-stat-card" :class="{ 'is-active': tab === 'people' }" @click="tab = 'people'">
               <span class="admin-stat-label">Qidirgan odamlar</span>
               <strong>{{ num(stats.people) }}</strong>
               <span class="admin-stat-detail">{{ num(stats.total) }} ta so'rov · {{ num(stats.people_registered) }} tasi ro'yxatdan o'tgan</span>
            </button>
            <button type="button" class="admin-stat-card" :class="{ 'is-active': tab === 'not_found' }" @click="tab = 'not_found'">
               <span class="admin-stat-label">Topa olmaganlar</span>
               <strong>{{ num(stats.people_empty) }}</strong>
               <span class="admin-stat-detail">kamida bir marta hech narsa topmagan kishi</span>
            </button>
            <button type="button" class="admin-stat-card" :class="{ 'is-active': tab === 'ad' }" @click="tab = 'ad'">
               <span class="admin-stat-label">E'lonni qidiruvga yozganlar</span>
               <strong>{{ num(stats.ad_like_people) }}</strong>
               <span class="admin-stat-detail">e'lon joylash o'rniga matnni qidiruvga yozgan</span>
            </button>
            <button type="button" class="admin-stat-card" :class="{ 'is-active': tab === 'watch' }" @click="tab = 'watch'">
               <span class="admin-stat-label">Kuzatuvdan foydalanadi</span>
               <strong>{{ saved ? num(saved.summary.people) : "·" }}</strong>
               <span class="admin-stat-detail">
                  <template v-if="saved">kishi · {{ num(saved.summary.active) }} ta faol kuzatuv</template>
                  <template v-else>yuklanmoqda…</template>
               </span>
            </button>
         </div>

         <section v-if="stats.daily.length" class="adm-card">
            <header class="adm-card-head">
               <h2>Kunlar bo'yicha qidirgan odamlar</h2>
               <span class="adm-card-meta">ustunni bosing</span>
            </header>
            <AdminColumnChart :rows="dailyRows" :series="[{ label: 'Qidirganlar', color: 'var(--chart-a)' }]" />
         </section>

         <AdminTabs v-model="tab" :tabs="tabs" />

         <!-- Natija bermagan so'zlar: talab bor, e'lon yo'q -->
         <section v-if="tab === 'not_found'" class="admin-chart-card">
            <p class="admin-card-subtitle mb-3!">Natija bermagan so'rovlar — necha kishi qidirgani bo'yicha.</p>
            <AdminRankList :rows="queryRows(stats.not_found)" empty="Hamma qidiruv natija bergan." :limit="15" />
         </section>

         <section v-else-if="tab === 'top'" class="admin-chart-card">
            <p class="admin-card-subtitle mb-3!">Eng ko'p odam qidirgan so'zlar va o'rtacha natijalar soni.</p>
            <AdminRankList :rows="queryRows(stats.top, true)" empty="Hali qidiruvlar yo'q." :limit="15" />
         </section>

         <!-- Kimlar qidiryapti: bir kishi — bir qator, bosilsa so'zlari ochiladi -->
         <section v-else-if="tab === 'people'" class="admin-chart-card">
            <p class="admin-card-subtitle mb-2!">Oxirgi qidirgan birinchi. Bosing — nimalarni yozgani.</p>
            <ul v-if="visibleSearchers.length" class="insight-list">
               <li v-for="row in visibleSearchers" :key="row.visitor">
                  <button type="button" class="insight-row" :aria-expanded="openVisitor === row.visitor" @click="toggle(row.visitor)">
                     <span class="adm-avatar is-small">{{ initial(row.user) }}</span>
                     <span class="adm-row-main">
                        <span class="adm-row-title">{{ row.user?.name ?? "Mehmon" }}</span>
                        <span class="adm-row-meta">
                           {{ row.queries }} xil so'z<template v-if="row.empty"> · {{ row.empty }} tasi topilmadi</template> · {{ timeAgo(row.last_at) }}
                        </span>
                     </span>
                     <ChevronDown class="size-4 shrink-0 opacity-50 transition" :class="{ 'rotate-180': openVisitor === row.visitor }" />
                  </button>
                  <div v-if="openVisitor === row.visitor" class="insight-detail">
                     <div class="flex flex-wrap gap-1.5">
                        <span v-for="item in row.recent" :key="item.query" class="insight-chip" :class="{ 'is-empty': !item.found }">
                           {{ item.query }}
                        </span>
                     </div>
                     <p class="admin-field-hint mt-2">
                        Xira — hech narsa topilmagan.
                        <template v-if="row.user">
                           <button type="button" class="admin-text-link" @click="openJourney(row.user.id, row.last_at)">Ilovadagi yo'li</button>
                        </template>
                        <template v-else>Mehmon: ro'yxatdan o'tmagan, har ilova ochilishi alohida sanaladi.</template>
                     </p>
                  </div>
               </li>
            </ul>
            <p v-else-if="!guestSearchers.length" class="admin-muted text-sm">Bu davrda hech kim qidirmagan.</p>
            <!-- Mehmonlar ismsiz — ro'yxatni to'ldirmasin: bitta yig'ma qator -->
            <button
               v-if="guestSearchers.length"
               type="button"
               class="admin-text-link mt-2 self-start bg-transparent border-0 p-0 cursor-pointer"
               @click="showGuests = !showGuests"
            >
               {{ showGuests ? "Mehmonlarni yashirish" : `Yana ${guestSearchers.length} mehmon (ro'yxatdan o'tmagan)` }}
            </button>
         </section>

         <!-- Qidiruvga e'lon matnini yozganlar -->
         <section v-else-if="tab === 'ad'" class="admin-chart-card">
            <p class="admin-card-subtitle mb-2!">
               Bu odamlar e'lon joylash o'rniga matnni qidiruvga yozgan. Endi ilova bunday matnda «E'lon joylash» kartasini chiqaradi va
               yozganini AI qoralamaga o'tkazadi.
            </p>
            <ul v-if="stats.ad_like.length" class="insight-list">
               <li v-for="row in stats.ad_like" :key="`${row.visitor}-${row.query}`" class="insight-row is-static">
                  <span class="adm-avatar is-small">{{ initial(row.user) }}</span>
                  <span class="adm-row-main">
                     <span class="insight-quote">«{{ row.query }}»</span>
                     <span class="adm-row-meta">
                        <template v-if="row.user">
                           <button type="button" class="admin-text-link" @click="openJourney(row.user.id, row.at)">{{ row.user.name }}</button>
                        </template>
                        <template v-else>Mehmon</template>
                        · {{ timeAgo(row.at) }}
                     </span>
                  </span>
                  <span v-if="row.posted_after" class="admin-badge admin-badge-success">keyin joyladi</span>
               </li>
            </ul>
            <p v-else class="admin-muted text-sm">Bu davrda qidiruvga e'lon yozilmagan.</p>
         </section>

         <!-- Kuzatuv: kim nimani kutyapti (davrga bog'liq emas — hozirgi holat) -->
         <template v-else>
            <p v-if="!saved" class="admin-panel admin-loading">Kuzatuvlar yuklanmoqda…</p>
            <template v-else>
               <section class="admin-chart-card">
                  <div class="admin-mini-stats">
                     <div><small>Kuzatuvlar</small><strong>{{ num(saved.summary.searches) }}</strong></div>
                     <div><small>Pauzada</small><strong>{{ num(saved.summary.paused) }}</strong></div>
                     <div><small>Xabar (7 kun)</small><strong>{{ num(saved.summary.notified_week) }}</strong></div>
                  </div>
                  <div class="admin-card-header">
                     <h2 class="admin-card-title">Nimani kutishyapti</h2>
                     <span class="admin-card-subtitle">hozirgi holat, sanaga bog'liq emas</span>
                  </div>
                  <AdminRankList
                     :rows="saved.top.map((row) => ({ label: row.query, value: row.people, detail: `${row.people} kishi` }))"
                     empty="Hali hech kim kuzatuvga qo'ymagan."
                  />
               </section>
               <section class="admin-chart-card">
                  <div class="admin-card-header">
                     <h2 class="admin-card-title">Kimlar kuzatyapti</h2>
                  </div>
                  <p v-if="saved.summary.unreachable" class="admin-card-subtitle -mt-1 mb-2!">
                     {{ saved.summary.unreachable }} kishiga bot yoza olmaydi — kuzatuv xabari ularga yetmaydi.
                  </p>
                  <ul v-if="saved.people.length" class="insight-list">
                     <li v-for="person in saved.people" :key="person.user.id" class="insight-row is-static items-start!">
                        <span class="adm-avatar is-small">{{ initial(person.user) }}</span>
                        <span class="adm-row-main">
                           <span class="flex items-center gap-2 min-w-0">
                              <button type="button" class="adm-row-title admin-text-link" @click="openJourney(person.user.id, null)">
                                 {{ person.user.name }}
                              </button>
                              <span v-if="!person.reachable" class="admin-badge admin-badge-muted">bot yoza olmaydi</span>
                           </span>
                           <span v-for="item in person.items" :key="item.id" class="adm-row-meta whitespace-normal!">
                              <b class="text-(--admin-ink) font-semibold">{{ item.label }}</b>
                              <template v-if="item.is_paused"> · pauzada</template>
                              · {{ item.last_notified_at ? `xabar: ${timeAgo(item.last_notified_at)}` : "hali xabar bo'lmagan" }}
                           </span>
                        </span>
                     </li>
                  </ul>
                  <p v-else class="admin-muted text-sm">Hali hech kim kuzatuvga qo'ymagan.</p>
               </section>
            </template>
         </template>
      </template>
   </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { ChevronDown } from "lucide-vue-next";
import AdminDateBar from "@admin/components/AdminDateBar.vue";
import AdminColumnChart from "@admin/components/AdminColumnChart.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminRankList from "@admin/components/AdminRankList.vue";
import AdminUserJourney from "@admin/components/AdminUserJourney.vue";
import { useDateSelection } from "@admin/modules/useDateSelection";
import { dayOfMonth, longLabel } from "@admin/modules/dates";
import AdminRepo, { type InsightUser, type SavedSearchStats, type SearchQueryRow, type SearchStats } from "@admin/entities/AdminRepo";
import { timeAgo } from "@shared/modules/formatters";

const tab = ref("not_found");

// Standart: oxirgi 7 kun (qidiruvlar bir kunda kam bo'ladi); istalgan kunni ham tanlash mumkin
const { selection, params } = useDateSelection({ date: null, days: 7 });
const stats = ref<SearchStats | null>(null);
const saved = ref<SavedSearchStats | null>(null);
const loading = ref(true);
const error = ref("");

const tabs = computed(() => [
   { value: "not_found", label: "Topilmadi", count: stats.value?.not_found.length },
   { value: "top", label: "Ko'p qidirilgan" },
   { value: "people", label: "Kimlar", count: stats.value?.people },
   { value: "ad", label: "E'lon yozganlar", count: stats.value?.ad_like.length },
   { value: "watch", label: "Kuzatuv", count: saved.value?.summary.people },
]);

const num = (value: number) => Number(value ?? 0).toLocaleString("ru-RU");
const initial = (user: InsightUser) => (user?.name?.trim()?.[0] ?? "?").toUpperCase();

function queryRows(rows: SearchQueryRow[], withResults = false) {
   return rows.map((row) => ({
      label: row.query,
      value: row.people,
      detail: `${num(row.people)} kishi · ${num(row.searches)} marta${withResults ? ` · ~${row.avg_results ?? 0} natija` : ""}`,
   }));
}

const dailyRows = computed(() =>
   (stats.value?.daily ?? []).map((row) => ({
      key: row.date,
      label: `${longLabel(row.date)} · ${num(row.searches)} so'rov`,
      short: String(dayOfMonth(row.date)),
      values: [row.people],
   })),
);

// Avval ismi bor odamlar; mehmonlar so'ralsa ostida
const showGuests = ref(false);
const guestSearchers = computed(() => (stats.value?.searchers ?? []).filter((row) => !row.user));
const visibleSearchers = computed(() => {
   const registered = (stats.value?.searchers ?? []).filter((row) => row.user);
   return showGuests.value ? [...registered, ...guestSearchers.value] : registered;
});

// Ochilgan qidiruvchi (so'zlari ko'rinadi)
const openVisitor = ref<string | null>(null);
const toggle = (visitor: string) => (openVisitor.value = openVisitor.value === visitor ? null : visitor);

// Ilovadagi yo'li: qidirgan kuni
const journey = ref<{ userId: number; date: string | null } | null>(null);
function openJourney(userId: number, at: string | null) {
   journey.value = { userId, date: at ? toLocalKey(at) : null };
}
function toLocalKey(iso: string) {
   const date = new Date(iso);
   return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
}

async function load() {
   loading.value = true;
   error.value = "";
   try {
      const { data } = await AdminRepo.searchStats(params());
      stats.value = data;
   } catch (exception) {
      console.error("Qidiruv statistikasi yuklanmadi.", exception);
      error.value = "Statistikani yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}

// Kuzatuvlar sanaga bog'liq emas — bir marta
async function loadSaved() {
   try {
      const { data } = await AdminRepo.savedSearches();
      saved.value = data;
   } catch (exception) {
      console.error("Kuzatuvlar yuklanmadi.", exception);
   }
}

watch(selection, load);
onMounted(() => {
   load();
   loadSaved();
});
</script>

<style scoped>
@media (min-width: 1100px) {
   .admin-stats-grid.is-four {
      grid-template-columns: repeat(4, minmax(0, 1fr));
   }
}

.insight-list {
   display: flex;
   flex-direction: column;
   margin: 0 -6px;
   padding: 0;
   list-style: none;
}

.insight-row {
   display: flex;
   width: 100%;
   min-height: 52px;
   align-items: center;
   gap: 10px;
   border: 0;
   border-radius: var(--r-sm);
   background: transparent;
   padding: 6px;
   color: inherit;
   font: inherit;
   text-align: left;
   cursor: pointer;
}

.insight-row.is-static {
   cursor: default;
}

button.insight-row:active,
button.insight-row:hover {
   background: var(--z-muted);
}

.insight-detail {
   margin: 0 6px 8px 50px;
}

.insight-chip {
   display: inline-flex;
   align-items: center;
   border: 1px solid var(--admin-line);
   border-radius: 999px;
   padding: 3px 10px;
   font-size: 12.5px;
   font-weight: 550;
}

.insight-chip.is-empty {
   color: var(--admin-muted);
   border-style: dashed;
}

.insight-quote {
   display: -webkit-box;
   overflow: hidden;
   -webkit-box-orient: vertical;
   -webkit-line-clamp: 3;
   line-clamp: 3;
   font-size: 14px;
   font-weight: 550;
   line-height: 1.35;
   overflow-wrap: anywhere;
}

.adm-avatar.is-small {
   width: 36px;
   height: 36px;
   font-size: 13px;
}
</style>
