<template>
   <AdminPage :title="relativeLabel(date)" :subtitle="longLabel(date)" :error="error" :retry="load">
      <template #actions><AdminDateBar v-model="selection" icon-only /></template>

      <AdminSkeleton v-if="loading && !data" />
      <template v-else-if="data">
         <!-- Ish kutayotgan narsalar (faqat bor bo'lsa) -->
         <ul v-if="attention.length" class="adm-list adm-attention">
            <li v-for="item in attention" :key="item.text">
               <RouterLink class="adm-row" :to="item.to">
                  <span class="adm-row-main"><span class="adm-row-title">{{ item.text }}</span></span>
                  <ChevronRight class="size-4" aria-hidden="true" />
               </RouterLink>
            </li>
         </ul>

         <!-- Bosilgan raqamning 14 kuni pastdagi grafikda -->
         <AdminStats v-model="metric" :items="metrics" :loading="loading" />
         <AdminColumnChart :rows="chart.rows" :series="chart.series" :unit="chart.unit" :initial="data.date" :class="{ 'is-loading': loading }" />

         <div class="adm-cols-2">
            <section class="adm-section">
               <header class="adm-section-head">
                  <h2>Yangi e'lonlar</h2>
                  <RouterLink v-if="data.metrics.ads" class="adm-link" :to="{ name: 'admin-products', query: { date: data.date } }">
                     Hammasi {{ num(data.metrics.ads) }}
                  </RouterLink>
               </header>
               <ul v-if="data.products.length" class="adm-list">
                  <li v-for="product in data.products" :key="product.id">
                     <RouterLink class="adm-row" :to="{ name: 'admin-products', query: { search: `#${product.id}`, open: product.id } }">
                        <span class="adm-row-main">
                           <span class="adm-row-title">{{ product.title }}</span>
                           <span class="adm-row-meta">
                              {{ joinParts(product.category ?? "Kategoriyasiz", product.district, product.is_bot && "AI", product.deleted && "arxivda") }}
                           </span>
                        </span>
                        <span class="adm-row-end">{{ clock(product.created_at) }}</span>
                     </RouterLink>
                  </li>
               </ul>
               <p v-else class="adm-empty">E'lon joylanmagan.</p>
            </section>

            <section class="adm-section">
               <header class="adm-section-head">
                  <h2>Yangi odamlar</h2>
                  <RouterLink v-if="data.metrics.new_users" class="adm-link" :to="{ name: 'admin-users', query: { date: data.date } }">
                     Hammasi {{ num(data.metrics.new_users) }}
                  </RouterLink>
               </header>
               <ul v-if="data.users.length" class="adm-list">
                  <li v-for="user in data.users" :key="user.id">
                     <RouterLink class="adm-row" :to="{ name: 'admin-users', query: { search: user.username || user.name, open: user.id } }">
                        <span class="adm-row-main">
                           <span class="adm-row-title">{{ user.name }}</span>
                           <span class="adm-row-meta">
                              {{ joinParts(user.district ?? "Shahar tanlamagan", user.products_count && `${user.products_count} ta e'lon`) }}
                           </span>
                        </span>
                        <span class="adm-row-end">{{ clock(user.created_at) }}</span>
                     </RouterLink>
                  </li>
               </ul>
               <p v-else class="adm-empty">Hech kim qo'shilmagan.</p>
            </section>
         </div>

         <p class="adm-note">
            {{ isToday ? "Bugun" : "Shu kuni" }} {{ num(data.metrics.sold) }} ta e'lon sotildi deb yopildi, {{ num(data.metrics.favorites) }} marta
            sevimliga qo'shildi. Hozir ilovada {{ num(data.totals.active_products) }} ta faol e'lon va {{ num(data.totals.users) }} odam bor, ulardan
            {{ num(data.totals.bot_reachable) }} tasiga bot yoza oladi.
         </p>
      </template>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { RouterLink } from "vue-router";
import { ChevronRight } from "lucide-vue-next";
import AdminColumnChart from "@admin/components/AdminColumnChart.vue";
import AdminDateBar from "@admin/components/AdminDateBar.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminStats from "@admin/components/AdminStats.vue";
import AdminRepo from "@admin/entities/AdminRepo";
import { dayOfMonth, longLabel, relativeLabel, todayKey } from "@admin/modules/dates";
import { clock, joinParts, num } from "@admin/modules/format";
import { useDateSelection } from "@admin/modules/useDateSelection";

type Metric = "ads" | "new_users" | "visitors" | "product_views" | "contacts" | "searches";
type Metrics = Record<Metric | "ads_ai" | "favorites" | "sold", number>;
type DayReport = {
   date: string;
   metrics: Metrics;
   previous: Metrics;
   trend: (Record<Metric | "ads_ai", number> & { date: string })[];
   products: {
      id: number;
      title: string;
      is_bot: boolean;
      deleted: boolean;
      created_at: string;
      category: string | null;
      district: string | null;
   }[];
   users: { id: number; name: string; username: string | null; district: string | null; products_count: number; created_at: string }[];
   /** system — darhol qarash kerak bo'lgan narsalar nomi */
   attention: { open_reports: number; struggles: number; pending_vitrinas: number; system: string[] };
   totals: { active_products: number; users: number; bot_reachable: number };
};

const METRICS: { key: Metric; label: string; unit: string }[] = [
   { key: "visitors", label: "Kirganlar", unit: "kishi" },
   { key: "new_users", label: "Yangi odamlar", unit: "kishi" },
   { key: "ads", label: "E'lonlar", unit: "ta" },
   { key: "product_views", label: "Ko'rildi", unit: "marta" },
   { key: "contacts", label: "Bog'landi", unit: "kishi" },
   { key: "searches", label: "Qidirdi", unit: "kishi" },
];

const { selection } = useDateSelection();
const date = computed(() => selection.value.date ?? todayKey());
const isToday = computed(() => date.value === todayKey());

const data = ref<DayReport | null>(null);
const loading = ref(true);
const error = ref("");

async function load() {
   loading.value = true;
   error.value = "";
   try {
      const { data: response } = await AdminRepo.day(date.value);
      // Server eski bo'lsa yoki boshqa narsa qaytarsa (masalan HTML) — sahifa yiqilmasin, sababini ko'rsatamiz
      if (!response?.metrics || !response.attention) throw new Error("Kutilmagan javob: /api/admin/day");
      data.value = response;
   } catch (exception) {
      console.error("Kunlik hisobot yuklanmadi.", exception);
      error.value = "Ma'lumot yuklanmadi. Server yangilanmagan bo'lishi mumkin: serverda php artisan optimize:clear bajaring.";
   } finally {
      loading.value = false;
   }
}
watch(date, load);
onMounted(load);

/** Admindan ish kutayotgan narsalar, eng muhimi birinchi */
const attention = computed(() => {
   const state = data.value?.attention;
   if (!state) return [];
   return [
      { show: state.system.length, text: `Tizimda muammo: ${state.system.join(", ")}`, to: { name: "admin-system" } },
      {
         show: state.open_reports,
         text: `${state.open_reports} ta e'longa shikoyat bor`,
         to: { name: "admin-products", query: { status: "reported" } },
      },
      {
         show: state.pending_vitrinas,
         text: `${state.pending_vitrinas} ta vitrina tasdiq kutyapti`,
         to: { name: "admin-vitrinas", query: { status: "pending" } },
      },
      {
         show: state.struggles,
         text: `${state.struggles} kishi e'lon qo'ya olmadi`,
         to: { name: "admin-process", query: { days: isToday.value ? "1" : "14" } },
      },
   ].filter((item) => item.show);
});

const metric = ref<string>("visitors");
const metrics = computed(() =>
   METRICS.map(({ key, label }) => ({
      key,
      label,
      value: data.value?.metrics[key] ?? 0,
      note: `${isToday.value ? "kecha" : "oldingi kuni"} ${num(data.value?.previous[key])}`,
   })),
);

/** Tanlangan raqamning 14 kuni; e'lonlarda odamlar va AI alohida qatlam */
const chart = computed(() => {
   const active = METRICS.find((item) => item.key === metric.value) ?? METRICS[0];
   const byAuthor = active.key === "ads";
   return {
      unit: active.unit,
      series: byAuthor
         ? [
              { label: "Odamlar", color: "var(--chart-a)" },
              { label: "AI", color: "var(--chart-b)" },
           ]
         : [{ label: active.label, color: "var(--chart-a)" }],
      rows: (data.value?.trend ?? []).map((row) => ({
         key: row.date,
         label: longLabel(row.date).toLowerCase(),
         short: String(dayOfMonth(row.date)),
         values: byAuthor ? [row.ads - row.ads_ai, row.ads_ai] : [row[active.key] ?? 0],
      })),
   };
});
</script>
