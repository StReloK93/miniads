<template>
   <AdminPage :error="error" :retry="load">
      <div class="adm-toolbar">
         <AdminTabs :model-value="filters.scope" :tabs="SCOPES" @update:model-value="(scope) => set({ scope })" />
         <p class="adm-note">{{ scopeHint }}</p>
      </div>

      <AdminSkeleton v-if="loading && !stats" />
      <template v-else-if="stats">
         <!-- Bosilgan son bo'yicha ro'yxat saralanadi -->
         <AdminStats
            :model-value="filters.sort"
            :loading="loading"
            :items="METRICS.map((metric) => ({ ...metric, value: stats!.totals[metric.key] }))"
            @update:model-value="(sort) => set({ sort })"
         />

         <ul v-if="roots.length" class="adm-ranks" :class="{ 'is-loading': loading }">
            <li v-for="node in roots" :key="node.id">
               <button type="button" class="adm-rank w-full text-left" @click="openId = node.id">
                  <span class="adm-rank-name">{{ node.name }}<span v-if="node.deleted" class="adm-mark"> o'chirilgan</span></span>
                  <span class="adm-rank-value">{{ num(node[sort]) }} {{ UNITS[sort] }}</span>
                  <span class="adm-track"><i :style="{ width: barWidth(node[sort]), background: sort === 'ai' ? 'var(--chart-b)' : undefined }" /></span>
               </button>
            </li>
         </ul>
         <p v-else class="adm-empty">Bu davrda ma'lumot yo'q.</p>
      </template>

      <AdminSheet :open="openNode !== null" :title="openNode?.name ?? ''" @close="openId = null">
         <template v-if="openNode">
            <dl class="adm-facts">
               <div><dt>E'lonlari ko'rildi</dt><dd>{{ num(openNode.views) }} marta</dd></div>
               <div><dt>Bo'lim ochildi</dt><dd>{{ num(openNode.opens) }} marta</dd></div>
               <div><dt>Odamlar qo'ygan e'lon</dt><dd>{{ num(openNode.people) }} ta</dd></div>
               <div><dt>AI qo'ygan e'lon</dt><dd>{{ num(openNode.ai) }} ta</dd></div>
            </dl>

            <section v-if="openNode.children.length" class="adm-section">
               <header class="adm-section-head"><h2>Ichki bo'limlar</h2></header>
               <ul class="adm-list">
                  <li v-for="child in openNode.children" :key="child.id" class="adm-row">
                     <span class="adm-row-main">
                        <span class="adm-row-title is-wrap">{{ child.path }}</span>
                        <span class="adm-row-meta">{{ num(child.people) }} ta odamlardan, {{ num(child.ai) }} ta AI'dan</span>
                     </span>
                     <span class="adm-row-end">{{ num(child.views) }} ko'rildi</span>
                  </li>
               </ul>
            </section>
         </template>
         <template v-if="openNode && (openNode.people || openNode.ai)" #actions>
            <BaseButton v-if="openNode.people" severity="secondary" @click="openProducts(openNode.id, 'user')">Odamlar e'lonlari</BaseButton>
            <BaseButton v-if="openNode.ai" severity="secondary" @click="openProducts(openNode.id, 'bot')">AI e'lonlari</BaseButton>
         </template>
      </AdminSheet>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useRouter } from "vue-router";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminStats from "@admin/components/AdminStats.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminRepo, { type CategoryStatRow, type CategoryStats, type CategoryStatsScope } from "@admin/entities/AdminRepo";
import { num } from "@admin/modules/format";
import { useUrlFilters } from "@admin/modules/useUrlFilters";
import BaseButton from "@shared/ui/BaseButton.vue";

type Metric = "views" | "people" | "ai";
type Node = CategoryStatRow & { path: string };
type RootNode = CategoryStatRow & { children: Node[] };

const SCOPES: { value: CategoryStatsScope; label: string }[] = [
   { value: "active", label: "Hozir" },
   { value: "7", label: "7 kun" },
   { value: "30", label: "30 kun" },
   { value: "all", label: "Hammasi" },
];
const METRICS: { key: Metric; label: string; note: string }[] = [
   { key: "views", label: "Ko'rildi", note: "marta" },
   { key: "people", label: "Odamlardan", note: "e'lon" },
   { key: "ai", label: "AI'dan", note: "e'lon" },
];
const UNITS: Record<Metric, string> = { views: "marta", people: "e'lon", ai: "e'lon" };

const { filters, set } = useUrlFilters(
   { scope: "active", sort: "views" },
   {
      scope: (value) => SCOPES.some((item) => item.value === value),
      sort: (value) => METRICS.some((item) => item.key === value),
   },
);
const scope = computed(() => filters.value.scope as CategoryStatsScope);
const sort = computed(() => filters.value.sort as Metric);

const stats = ref<CategoryStats | null>(null);
const loading = ref(true);
const error = ref("");

const scopeHint = computed(() => {
   if (scope.value === "active") return "Hozir ilovada turgan e'lonlar va oxirgi 30 kundagi ko'rishlar.";
   if (scope.value === "all") return "Boshidan beri qo'yilgan barcha e'lonlar va barcha ko'rishlar.";
   return `Oxirgi ${scope.value} kunda qo'yilgan e'lonlar va shu kunlardagi ko'rishlar.`;
});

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

const max = computed(() => Math.max(1, ...roots.value.map((node) => node[sort.value])));
const barWidth = (value: number) => (value ? `${Math.max(2, Math.round((value / max.value) * 100))}%` : "0%");

const openId = ref<number | null>(null);
const openNode = computed(() => roots.value.find((node) => node.id === openId.value) ?? null);

const router = useRouter();
function openProducts(categoryId: number, source: "user" | "bot") {
   router.push({
      name: "admin-products",
      query: { category_id: String(categoryId), is_bot: source, status: scope.value === "active" ? "active" : undefined },
   });
}

async function load() {
   loading.value = true;
   error.value = "";
   try {
      stats.value = (await AdminRepo.categoryStats(scope.value)).data;
   } catch (exception) {
      console.error("Kategoriyalar tahlili yuklanmadi.", exception);
      error.value = "Ma'lumotni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}
watch(scope, load);
onMounted(load);
</script>
