<template>
   <section class="admin-page">
      <header class="admin-page-heading">
         <div>
            <h1>Kategoriyalar tahlili</h1>
            <p class="admin-muted">Qaysi kategoriyaga ko'p kirishadi va unga kim e'lon qo'yyapti: odamlar yoki AI.</p>
         </div>
      </header>

      <div class="flex flex-wrap items-center justify-between gap-2">
         <div class="adm-segment" role="group" aria-label="Davr">
            <button
               v-for="option in SCOPES"
               :key="option.value"
               type="button"
               :class="{ 'is-active': scope === option.value }"
               :aria-pressed="scope === option.value"
               @click="scope = option.value"
            >
               {{ option.label }}
            </button>
         </div>
         <span v-if="loading && stats" class="text-xs text-(--admin-muted)">yuklanmoqda…</span>
      </div>
      <p class="admin-field-hint -mt-1">{{ scopeHint }}</p>

      <p v-if="error" class="admin-alert admin-alert-error">
         {{ error }}
         <button type="button" class="admin-text-link ml-2" @click="load">Qayta urinish</button>
      </p>
      <div v-if="loading && !stats" class="admin-panel admin-loading">Yuklanmoqda…</div>

      <template v-if="stats">
         <!-- Uchta asosiy son; bosilsa ro'yxat shu bo'yicha saralanadi -->
         <div class="admin-stats-grid">
            <button
               v-for="metric in METRICS"
               :key="metric.key"
               type="button"
               class="admin-stat-card"
               :class="{ 'is-active': sort === metric.key }"
               :aria-pressed="sort === metric.key"
               @click="sort = metric.key"
            >
               <span class="admin-stat-label">{{ metric.label }}</span>
               <strong>{{ num(stats.totals[metric.key]) }}</strong>
               <span class="admin-stat-detail">{{ totalDetail(metric.key) }}</span>
            </button>
         </div>

         <section class="adm-card">
            <header class="adm-card-head">
               <h2>{{ activeMetric.title }}</h2>
               <span class="adm-card-meta">bosing — batafsil</span>
            </header>

            <ul v-if="roots.length" class="cat-list">
               <li v-for="node in roots" :key="node.id">
                  <button
                     type="button"
                     class="cat-row"
                     :aria-expanded="openId === node.id"
                     @click="openId = openId === node.id ? null : node.id"
                  >
                     <span class="cat-name">
                        {{ node.name }}
                        <small v-if="node.deleted">o'chirilgan</small>
                     </span>
                     <span class="cat-value">{{ num(node[sort]) }} <small>{{ UNITS[sort] }}</small></span>
                     <span class="cat-track">
                        <span :class="`is-${sort}`" :style="{ width: barWidth(node[sort], rootMax) }" />
                     </span>
                     <span class="cat-meta">{{ meta(node) }}</span>
                  </button>

                  <div v-if="openId === node.id" class="cat-children">
                     <ul v-if="node.children.length" class="cat-list">
                        <li v-for="child in node.children" :key="child.id" class="cat-child">
                           <span class="cat-name">
                              {{ child.path }}
                              <small v-if="child.deleted">o'chirilgan</small>
                           </span>
                           <span class="cat-value">{{ num(child[sort]) }} <small>{{ UNITS[sort] }}</small></span>
                           <span class="cat-track">
                              <span :class="`is-${sort}`" :style="{ width: barWidth(child[sort], node[sort]) }" />
                           </span>
                           <span class="cat-meta">{{ meta(child) }}</span>
                        </li>
                     </ul>

                     <div class="cat-links">
                        <RouterLink
                           v-if="node.people"
                           class="adm-link"
                           :to="{ name: 'admin-products', query: productsQuery(node.id, 'user') }"
                        >
                           Odamlar e'lonlari
                        </RouterLink>
                        <RouterLink v-if="node.ai" class="adm-link" :to="{ name: 'admin-products', query: productsQuery(node.id, 'bot') }">
                           AI e'lonlari
                        </RouterLink>
                     </div>
                  </div>
               </li>
            </ul>
            <p v-else class="adm-empty">Bu davrda ma'lumot yo'q.</p>
         </section>

         <p class="admin-field-hint px-1">
            Ko'rish — e'lon sahifasi ochilgani (bir odam bir necha marta ochsa, har biri sanaladi).
            Ochildi — kategoriya ro'yxati ochilgani. AI — Telegram kanallardan avtomatik olingan e'lonlar.
         </p>
      </template>
   </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { RouterLink, useRoute, useRouter } from "vue-router";
import AdminRepo, { type CategoryStatRow, type CategoryStats, type CategoryStatsScope } from "@admin/entities/AdminRepo";

type Metric = "views" | "people" | "ai";
type Node = CategoryStatRow & { path: string };
type RootNode = CategoryStatRow & { children: Node[] };

const SCOPES: { value: CategoryStatsScope; label: string }[] = [
   { value: "active", label: "Faol" },
   { value: "7", label: "7 kun" },
   { value: "30", label: "30 kun" },
   { value: "all", label: "Hammasi" },
];
const METRICS: { key: Metric; label: string; title: string }[] = [
   { key: "views", label: "Kirishlar", title: "Qaysi kategoriyaga ko'p kirishadi" },
   { key: "people", label: "Odamlar e'lonlari", title: "Odamlar qayerga e'lon qo'yyapti" },
   { key: "ai", label: "AI e'lonlari", title: "AI qayerga e'lon qo'yyapti" },
];

const UNITS: Record<Metric, string> = { views: "ko'rish", people: "odam", ai: "AI" };

const route = useRoute();
const router = useRouter();

// Tanlov URL'da: sahifa yangilansa yoki orqaga qaytilsa ham o'sha ko'rinish
const scope = ref<CategoryStatsScope>(SCOPES.some((item) => item.value === route.query.scope) ? (route.query.scope as CategoryStatsScope) : "active");
const sort = ref<Metric>(METRICS.some((item) => item.key === route.query.sort) ? (route.query.sort as Metric) : "views");
const openId = ref<number | null>(null);

const stats = ref<CategoryStats | null>(null);
const loading = ref(true);
const error = ref("");

const num = (value: number) => Number(value ?? 0).toLocaleString("ru-RU");
const activeMetric = computed(() => METRICS.find((metric) => metric.key === sort.value)!);

const scopeHint = computed(() => {
   switch (scope.value) {
      case "active":
         return "E'lonlar — hozir saytda turganlari. Kirishlar — oxirgi 30 kun.";
      case "all":
         return "Boshidan beri qo'yilgan barcha e'lonlar (muddati tugagan va o'chirilganlari ham) va barcha kirishlar.";
      default:
         return `Oxirgi ${scope.value} kunda qo'yilgan e'lonlar (keyin o'chganlari ham) va shu kunlardagi kirishlar.`;
   }
});

function totalDetail(key: Metric) {
   const totals = stats.value!.totals;
   if (key === "views") return `e'lon ko'rildi · ${num(totals.opens)} marta kategoriya ochildi`;
   const all = totals.people + totals.ai;
   const share = all ? Math.round((totals[key] / all) * 100) : 0;
   return `${share}% · ${scope.value === "active" ? "hozir faol" : "qo'yilgan"}`;
}

/** Kategoriya daraxti: har bo'lim o'z ichki bo'limlari yig'indisi bilan */
const roots = computed<RootNode[]>(() => {
   const list = stats.value?.categories ?? [];
   const byId = new Map(list.map((item) => [item.id, item]));
   const childrenOf = new Map<number | null, CategoryStatRow[]>();
   for (const item of list) {
      const parent = item.parent_id !== null && byId.has(item.parent_id) ? item.parent_id : null;
      childrenOf.set(parent, [...(childrenOf.get(parent) ?? []), item]);
   }

   const sum = (item: CategoryStatRow, seen = new Set<number>()): CategoryStatRow => {
      const total = { ...item };
      seen.add(item.id);
      for (const child of childrenOf.get(item.id) ?? []) {
         if (seen.has(child.id)) continue;
         const sub = sum(child, seen);
         total.views += sub.views;
         total.opens += sub.opens;
         total.people += sub.people;
         total.ai += sub.ai;
      }
      return total;
   };
   const hasData = (item: CategoryStatRow) => item.views + item.opens + item.people + item.ai > 0;
   const byMetric = (a: CategoryStatRow, b: CategoryStatRow) => b[sort.value] - a[sort.value] || b.views - a.views;

   // Ichki bo'limlar bitta ro'yxatda: "Ota › Bola" yo'li bilan, har biri faqat o'z soni bilan (takror sanalmaydi)
   const descendants = (root: CategoryStatRow): Node[] => {
      // Ichki bo'limi yo'q kategoriyada ro'yxat kerak emas — sonlar tepadagi qatorda
      if (!(childrenOf.get(root.id) ?? []).length) return [];
      const result: Node[] = hasData(root) ? [{ ...root, path: "Bo'limning o'zi" }] : [];
      const seen = new Set([root.id]);
      const walk = (parentId: number, prefix: string) => {
         for (const child of childrenOf.get(parentId) ?? []) {
            if (seen.has(child.id)) continue;
            seen.add(child.id);
            const path = prefix ? `${prefix} › ${child.name}` : child.name;
            if (hasData(child)) result.push({ ...child, path });
            walk(child.id, path);
         }
      };
      walk(root.id, "");
      return result.sort(byMetric);
   };

   return (childrenOf.get(null) ?? [])
      .map((root) => ({ ...sum(root), children: descendants(root) }))
      .filter(hasData)
      .sort(byMetric);
});

const rootMax = computed(() => Math.max(1, ...roots.value.map((node) => node[sort.value])));

function barWidth(value: number, max: number) {
   if (!value || !max) return "0%";
   return `${Math.max(2, Math.round((value / max) * 100))}%`;
}

/** Qolgan sonlar (saralangani o'ngda katta turadi — takrorlanmaydi) */
function meta(row: CategoryStatRow) {
   const parts: [keyof CategoryStatRow, string][] = [
      ["views", "ko'rish"],
      ["opens", "ochildi"],
      ["people", "odam"],
      ["ai", "AI"],
   ];
   return parts
      .filter(([key]) => key !== sort.value)
      .map(([key, label]) => `${num(row[key] as number)} ${label}`)
      .join(" · ");
}

function productsQuery(categoryId: number, source: "user" | "bot") {
   return {
      category_id: String(categoryId),
      is_bot: source,
      status: scope.value === "active" ? "active" : "all",
   };
}

async function load() {
   loading.value = true;
   error.value = "";
   try {
      const { data } = await AdminRepo.categoryStats(scope.value);
      stats.value = data;
   } catch (exception) {
      console.error("Kategoriyalar tahlili yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}

watch(scope, () => {
   openId.value = null;
   load();
});
watch([scope, sort], () => {
   router.replace({
      query: {
         ...route.query,
         scope: scope.value === "active" ? undefined : scope.value,
         sort: sort.value === "views" ? undefined : sort.value,
      },
   });
});
onMounted(load);
</script>

<style scoped>
.cat-list {
   display: grid;
   gap: 2px;
   margin: 0 -6px;
   padding: 0;
   list-style: none;
}

.cat-row,
.cat-child {
   display: grid;
   width: 100%;
   grid-template-columns: minmax(0, 1fr) auto;
   gap: 4px 10px;
   border: 0;
   border-radius: var(--r-sm);
   background: transparent;
   padding: 8px 6px;
   color: inherit;
   font: inherit;
   text-align: left;
}

.cat-row {
   cursor: pointer;
}

.cat-row:hover,
.cat-row[aria-expanded="true"] {
   background: var(--z-muted);
}

.cat-name {
   overflow: hidden;
   font-size: 14px;
   font-weight: 600;
   text-overflow: ellipsis;
   white-space: nowrap;
}

.cat-child .cat-name {
   font-size: 13px;
   font-weight: 550;
}

.cat-name small {
   margin-left: 4px;
   color: var(--admin-muted);
   font-size: 11.5px;
   font-weight: 500;
}

.cat-value {
   font-size: 14px;
   font-weight: 700;
   font-variant-numeric: tabular-nums;
}

.cat-value small {
   color: var(--admin-muted);
   font-size: 11.5px;
   font-weight: 500;
}

.cat-track {
   grid-column: 1 / -1;
   height: 6px;
   overflow: hidden;
   border-radius: 999px;
   background: var(--chart-track);
}

.cat-child .cat-track {
   height: 4px;
}

.cat-track span {
   display: block;
   height: 100%;
   border-radius: 999px;
}

.cat-track .is-views {
   background: color-mix(in srgb, var(--z-foreground) 40%, transparent);
}

.cat-track .is-people {
   background: var(--chart-a);
}

.cat-track .is-ai {
   background: var(--chart-b);
}

.cat-meta {
   grid-column: 1 / -1;
   color: var(--admin-muted);
   font-size: 12px;
   font-variant-numeric: tabular-nums;
}

.cat-children {
   margin: 4px 0 10px 12px;
   border-left: 2px solid var(--chart-track);
   padding-left: 10px;
}

.cat-links {
   display: flex;
   flex-wrap: wrap;
   gap: 6px;
   margin-top: 8px;
}
</style>
