<template>
   <section class="admin-page">
      <AdminUserJourney :user-id="journey?.userId ?? null" :date="journey?.date" @close="journey = null" />
      <header class="admin-page-heading">
         <div>
            <h1>Jarayon</h1>
            <p class="admin-muted">Odamlar ilovada qaysi qadamgacha boradi, qachon kiradi va kim doimiy foydalanuvchi.</p>
         </div>
      </header>

      <AdminTabs v-model="tab" :tabs="tabs" />

      <p v-if="error" class="admin-alert admin-alert-error">{{ error }}</p>

      <!-- JARAYON: voronka va kirish soatlari (xom yozuvlardan, oxirgi 14 kun) -->
      <template v-if="tab === 'process'">
         <div class="flex items-center justify-between gap-3">
            <div class="adm-segment" role="group" aria-label="Davr">
               <button
                  v-for="option in PERIODS"
                  :key="option.days"
                  type="button"
                  :class="{ 'is-active': days === option.days }"
                  :aria-pressed="days === option.days"
                  @click="days = option.days"
               >
                  {{ option.label }}
               </button>
            </div>
            <span v-if="processLoading" class="text-xs text-(--admin-muted)">yuklanmoqda…</span>
         </div>

         <div v-if="!process" class="admin-panel admin-loading">Jarayon yuklanmoqda…</div>
         <template v-else>
            <!-- Bir jumlada: nima bo'lyapti -->
            <section class="adm-card">
               <p class="process-story">{{ story }}</p>
            </section>

            <div class="adm-grid-2 items-start">
               <section class="adm-card">
                  <header class="adm-card-head">
                     <h2>Xaridor yo'li</h2>
                     <span class="adm-card-meta">kishi · kirganlarga nisbatan</span>
                  </header>
                  <AdminRankList :rows="buyerRows" empty="Bu davrda hech kim kirmagan." :limit="8" />
               </section>
               <section class="adm-card">
                  <header class="adm-card-head">
                     <h2>Sotuvchi yo'li</h2>
                     <span class="adm-card-meta">e'lon qo'yish</span>
                  </header>
                  <AdminRankList :rows="sellerRows" empty="Bu davrda hech kim e'lon qo'yishni boshlamagan." />
                  <p v-if="process.funnel.create_started > process.funnel.created" class="admin-field-hint mt-2">
                     {{ num(process.funnel.create_started - process.funnel.created) }} kishi boshlab, joylamay chiqib ketdi —
                     ismlari: <RouterLink class="admin-text-link" :to="{ name: 'admin-activity' }">Faollik → E'lon qo'ya olmaganlar</RouterLink>
                  </p>
               </section>
            </div>

            <section class="adm-card">
               <header class="adm-card-head">
                  <h2>Qaysi payt kirishadi</h2>
                  <span class="adm-card-meta">hafta kuni × soat</span>
               </header>
               <AdminHeatmap :matrix="process.heatmap" />
               <p class="admin-field-hint mt-2">
                  Har katak — o'sha soatda ilovani ochgan odamlar (oxirgi {{ process.days }} kun yig'indisi). Post yuborish yoki
                  kanalga e'lon chiqarish uchun eng to'q kataklar qulay.
               </p>
            </section>
         </template>
      </template>

      <!-- FAOL ODAMLAR: ro'yxatdan o'tganlar, kunlar bo'yicha -->
      <template v-else>
         <div v-if="!audience" class="admin-panel admin-loading">Foydalanuvchilar yuklanmoqda…</div>
         <template v-else>
            <div class="admin-stats-grid">
               <RouterLink class="admin-stat-card no-underline" :to="{ name: 'admin-users', query: { segment: 'today' } }">
                  <span class="admin-stat-label">Bugun kirgan</span>
                  <strong>{{ num(audience.summary.today) }}</strong>
                  <span class="admin-stat-detail">kecha {{ num(audience.summary.yesterday) }} kishi</span>
               </RouterLink>
               <article class="admin-stat-card">
                  <span class="admin-stat-label">Shu hafta kirgan</span>
                  <strong>{{ num(audience.summary.week) }}</strong>
                  <span class="admin-stat-detail">jami {{ num(audience.summary.users) }} foydalanuvchidan {{ percent(audience.summary.week, audience.summary.users) }}</span>
               </article>
               <RouterLink class="admin-stat-card no-underline" :to="{ name: 'admin-users', query: { segment: 'loyal' } }">
                  <span class="admin-stat-label">Sodiq foydalanuvchilar</span>
                  <strong>{{ num(audience.summary.loyal) }}</strong>
                  <span class="admin-stat-detail">{{ audience.summary.loyal_min_days }}+ kun kirgan va bugun yoki kecha ham kirgan</span>
               </RouterLink>
            </div>

            <section class="adm-card">
               <header class="adm-card-head">
                  <h2>Kunlar bo'yicha kirganlar</h2>
                  <span class="adm-card-meta">30 kun</span>
               </header>
               <AdminColumnChart :rows="audienceRows" :series="AUDIENCE_SERIES" />
               <p class="admin-field-hint mt-1">Ro'yxatdan o'tganlar. Qaytgan — avval ham kirgan, yangi — o'sha kuni birinchi marta kirgan.</p>
            </section>

            <div class="adm-grid-2 items-start">
               <section class="adm-card">
                  <header class="adm-card-head">
                     <h2>Necha kun kirgan</h2>
                     <span class="adm-card-meta">ro'yxatdan o'tganidan beri</span>
                  </header>
                  <AdminRankList :rows="frequencyRows" empty="Hali ma'lumot yo'q." />
                  <p class="admin-field-hint mt-2">Bir kunda necha marta ochgani ahamiyatsiz — kunlar sanaladi.</p>
               </section>

               <section class="adm-card">
                  <header class="adm-card-head">
                     <h2>Sodiqlar</h2>
                     <span class="adm-card-meta">bosing — ilovadagi yo'li</span>
                  </header>
                  <ul v-if="audience.loyal.length" class="adm-rows is-compact">
                     <li v-for="user in visibleLoyal" :key="user.id">
                        <button type="button" class="adm-row loyal-row" @click="journey = { userId: user.id, date: user.last_date }">
                           <span class="adm-avatar is-small">{{ (user.name?.trim()?.[0] ?? "?").toUpperCase() }}</span>
                           <span class="adm-row-main">
                              <span class="adm-row-title">{{ user.name }}</span>
                              <span class="adm-row-meta">
                                 {{ sinceLabel(user.first_date) }} · 7 kunda {{ user.week_days }} kun<template v-if="user.products_count">
                                    · {{ user.products_count }} e'lon</template
                                 >
                              </span>
                              <span class="adm-row-meta">oxirgi: {{ lastSeen(user) }}</span>
                           </span>
                           <span class="adm-count" :title="`${user.visit_days} kun kirgan`">{{ user.visit_days }}<small class="loyal-unit">kun</small></span>
                        </button>
                     </li>
                  </ul>
                  <p v-else class="adm-empty">Hali sodiq foydalanuvchi yo'q.</p>
                  <button
                     v-if="audience.loyal.length > LOYAL_LIMIT"
                     type="button"
                     class="admin-text-link mt-2 bg-transparent border-0 p-0 cursor-pointer"
                     @click="showAllLoyal = !showAllLoyal"
                  >
                     {{ showAllLoyal ? "Yig'ish" : `Yana ${audience.loyal.length - LOYAL_LIMIT} kishi` }}
                  </button>
               </section>
            </div>
         </template>
      </template>
   </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminRankList from "@admin/components/AdminRankList.vue";
import AdminHeatmap from "@admin/components/AdminHeatmap.vue";
import AdminColumnChart from "@admin/components/AdminColumnChart.vue";
import AdminUserJourney from "@admin/components/AdminUserJourney.vue";
import AdminRepo, { type AudienceStats, type ProcessStats } from "@admin/entities/AdminRepo";
import { dayOfMonth, fromKey, longLabel, todayKey } from "@admin/modules/dates";
import { timeAgo } from "@shared/modules/formatters";

const PERIODS = [
   { days: 1, label: "Bugun" },
   { days: 7, label: "7 kun" },
   { days: 14, label: "14 kun" },
];
const AUDIENCE_SERIES = [
   { label: "Qaytgan", color: "var(--chart-returning)" },
   { label: "Yangi", color: "var(--chart-new)" },
];
const LOYAL_LIMIT = 12;

const tabs = [
   { value: "process", label: "Jarayon" },
   { value: "people", label: "Faol odamlar" },
];
const tab = ref("process");
const days = ref(7);

const process = ref<ProcessStats | null>(null);
const audience = ref<AudienceStats | null>(null);
const processLoading = ref(false);
const error = ref("");
const showAllLoyal = ref(false);
const journey = ref<{ userId: number; date: string | null } | null>(null);

const num = (value: number) => Number(value ?? 0).toLocaleString("ru-RU");
const percent = (part: number, whole: number) => (whole ? `${Math.round((part / whole) * 100)}%` : "0%");

/* ---------- Jarayon ---------- */

function stageRow(label: string, value: number, base: number) {
   return { label, value, detail: `${num(value)} kishi · ${percent(value, base)}` };
}

const buyerRows = computed(() => {
   const funnel = process.value?.funnel;
   if (!funnel || !funnel.visited) return [];
   const base = funnel.visited;
   return [
      stageRow("Ilovaga kirdi", funnel.visited, base),
      stageRow("E'lon ochib ko'rdi", funnel.viewed, base),
      stageRow("Qidirdi", funnel.searched, base),
      stageRow("Sotuvchiga bog'landi", funnel.contacted, base),
      stageRow("Sevimliga qo'shdi", funnel.favorited, base),
      stageRow("Kuzatuvga qo'ydi", funnel.watched, base),
   ];
});

const sellerRows = computed(() => {
   const funnel = process.value?.funnel;
   if (!funnel || !funnel.create_started) return [];
   return [
      stageRow("E'lon qo'yishni boshladi", funnel.create_started, funnel.create_started),
      stageRow("Joyladi", funnel.created, funnel.create_started),
   ];
});

/** Oddiy til bilan xulosa: kirdi → ko'rdi → qidirdi → bog'landi; e'lon qo'yish */
const story = computed(() => {
   const data = process.value;
   if (!data) return "";
   const f = data.funnel;
   const period = data.days === 1 ? "Bugun" : `Oxirgi ${data.days} kunda`;
   if (!f.visited) return `${period} hech kim kirmagan.`;
   const parts = [
      `${period} ${num(f.visited)} kishi kirdi (${num(data.registered)} ro'yxatdan o'tgan, ${num(data.guests)} mehmon).`,
      `Ulardan ${percent(f.viewed, f.visited)} e'lon ochdi, ${percent(f.searched, f.visited)} qidirdi, ${num(f.contacted)} kishi sotuvchiga qo'ng'iroq qildi yoki yozdi.`,
   ];
   if (f.create_started) parts.push(`${num(f.create_started)} kishi e'lon qo'yishni boshladi, ${num(f.created)} tasi joyladi.`);
   return parts.join(" ");
});

async function loadProcess() {
   processLoading.value = true;
   error.value = "";
   try {
      const { data } = await AdminRepo.process(days.value);
      process.value = data;
   } catch (exception) {
      console.error("Jarayon yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   } finally {
      processLoading.value = false;
   }
}

/* ---------- Faol odamlar ---------- */

const audienceRows = computed(() =>
   (audience.value?.daily ?? []).map((row) => ({
      key: row.date,
      label: longLabel(row.date),
      short: String(dayOfMonth(row.date)),
      values: [row.returning, row.new],
   })),
);

const frequencyRows = computed(() =>
   (audience.value?.frequency ?? []).map((row) => ({
      label: row.label,
      value: row.value,
      detail: `${num(row.value)} kishi · ${percent(row.value, audience.value?.summary.users ?? 0)}`,
   })),
);

const visibleLoyal = computed(() => (showAllLoyal.value ? audience.value?.loyal : audience.value?.loyal.slice(0, LOYAL_LIMIT)) ?? []);

/** "21 kundan beri" — birinchi kirgan kunidan */
function sinceLabel(firstDate: string) {
   const daysSince = Math.round((fromKey(todayKey()).getTime() - fromKey(firstDate).getTime()) / 86_400_000);
   return daysSince < 1 ? "bugundan beri" : `${daysSince} kundan beri`;
}

function lastSeen(user: AudienceStats["loyal"][number]) {
   if (user.last_active_at) return timeAgo(user.last_active_at);
   return user.last_date === todayKey() ? "bugun" : "kecha";
}

async function loadAudience() {
   try {
      const { data } = await AdminRepo.audience();
      audience.value = data;
   } catch (exception) {
      console.error("Auditoriya yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   }
}

watch(days, loadProcess);
watch(tab, (value) => {
   if (value === "people" && !audience.value) loadAudience();
   if (value === "process" && !process.value) loadProcess();
});
onMounted(() => {
   // AdminTabs URL'dagi tabni mount'da qo'yadi — watch o'sha yukni oladi
   if (tab.value === "process") loadProcess();
});
</script>

<style scoped>
.process-story {
   margin: 0;
   font-size: 14.5px;
   line-height: 1.5;
}

.loyal-row {
   width: 100%;
   border: 0;
   background: transparent;
   font: inherit;
   text-align: left;
   cursor: pointer;
}

.loyal-row:hover,
.loyal-row:active {
   background: var(--z-muted);
}

.loyal-unit {
   margin-left: 2px;
   color: var(--admin-muted);
   font-size: 11px;
   font-weight: 600;
}

.adm-avatar.is-small {
   width: 36px;
   height: 36px;
   font-size: 13px;
}
</style>
