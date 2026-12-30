<template>
   <AdminPage :error="openProduct ? '' : error" :retry="reload" :notice="notice">
      <div class="adm-toolbar">
         <AdminFilters
            :search="filters.search"
            placeholder="Nomi, telefon yoki #ID"
            :tags="tags"
            :total="pagination?.total"
            @update:search="(search) => set({ search })"
            @remove="removeTag"
            @clear="set(NO_FILTERS)"
         >
            <div class="adm-field">
               <span>Kategoriya</span>
               <FieldSelect
                  :model-value="filters.category_id"
                  :options="categoryOptions"
                  placeholder="Barcha kategoriyalar"
                  @update:model-value="(category_id: string) => set({ category_id })"
               />
            </div>
            <div class="adm-field">
               <span>Hudud</span>
               <FieldSelect
                  :model-value="filters.district_id"
                  :options="districtOptions"
                  placeholder="Barcha hududlar"
                  @update:model-value="(district_id: string) => set({ district_id })"
               />
            </div>
            <AdminOptions label="Kim joylagan" :model-value="filters.is_bot" :options="SOURCES" @update:model-value="(is_bot) => set({ is_bot })" />
            <AdminOptions
               label="Telefon raqami"
               :model-value="filters.duplicates"
               :options="[
                  { value: '', label: 'Farqi yo\'q' },
                  { value: '1', label: 'Bir necha e\'londa bor', count: counts.duplicates },
               ]"
               @update:model-value="(duplicates) => set({ duplicates })"
            />
            <AdminOptions label="Tartib" :model-value="filters.sort" :options="SORTS" @update:model-value="(sort) => set({ sort })" />
         </AdminFilters>
         <AdminTabs :model-value="filters.status" :tabs="statusTabs" @update:model-value="(status) => set({ status })" />
      </div>

      <section class="adm-section">
         <header v-if="products.length" class="adm-list-head">
            <template v-if="selection.active.value">
               <span>{{ selection.count.value ? `${selection.count.value} ta tanlandi` : "E'lonlarni belgilang" }}</span>
               <button type="button" class="adm-link" @click="selection.stop">Bekor qilish</button>
            </template>
            <template v-else>
               <span>{{ num(pagination?.total) }} ta e'lon</span>
               <button type="button" class="adm-link" @click="selection.start">Tanlash</button>
            </template>
         </header>

         <AdminSkeleton v-if="loading && !products.length" />
         <p v-else-if="!products.length" class="adm-empty">Bunday e'lon yo'q.</p>
         <div v-else class="adm-table" :class="{ 'is-loading': loading }" style="--cols: minmax(0, 1fr) 150px 110px 70px 90px 100px">
            <div class="adm-table-head">
               <span>E'lon</span><span>Kategoriya</span><span>Hudud</span><span class="is-num">Ko'rildi</span>
               <span class="is-num">Bog'landi</span><span class="is-num">Joylangan</span>
            </div>
            <ul class="adm-list">
               <li v-for="product in products" :key="product.id">
                  <button
                     type="button"
                     class="adm-row is-pressable"
                     :aria-pressed="selection.active.value ? selection.selected.value.includes(product.id) : undefined"
                     v-on="selection.handlers(product.id)"
                  >
                     <span class="adm-row-lead">
                        <span v-if="selection.active.value" class="adm-check" :class="{ 'is-on': selection.selected.value.includes(product.id) }">
                           <Check class="size-3.5" stroke-width="3" aria-hidden="true" />
                        </span>
                        <span class="adm-row-main">
                           <span class="adm-row-title">{{ product.title }}</span>
                           <span class="adm-row-meta">
                              <span v-if="product.open_reports_count" class="adm-mark is-danger">{{ product.open_reports_count }} shikoyat, </span>
                              <span v-if="statusNote(product)" class="adm-mark is-warning">{{ statusNote(product) }}, </span>
                              {{ joinParts(formatProductPrice(product.price, product.price_type), product.is_bot && "AI") }}<span
                                 class="adm-cell-phone"
                                 >{{ joinTail(product.category?.name, product.district?.name) }}</span
                              >
                           </span>
                        </span>
                     </span>
                     <span class="adm-row-end adm-cell-phone">
                        <b>{{ num(product.views_count) }}</b> ko'rildi<br />{{ timeAgo(product.created_at) }}
                     </span>
                     <span class="adm-cell-wide">{{ product.category?.name ?? "Kategoriyasiz" }}</span>
                     <span class="adm-cell-wide">{{ product.district?.name ?? "Butun viloyat" }}</span>
                     <span class="adm-cell-wide is-num">{{ num(product.views_count) }}</span>
                     <span class="adm-cell-wide is-num">{{ num(contacts(product)) }}</span>
                     <span class="adm-cell-wide is-num">{{ timeAgo(product.created_at) }}</span>
                  </button>
               </li>
            </ul>
         </div>
         <AdminPager :meta="pagination" :loading="loading" @go="load" />
      </section>

      <!-- Tanlanganlar bilan ishlash -->
      <div v-if="selection.count.value" class="adm-floatbar">
         <BaseButton severity="secondary" :disabled="selection.count.value >= products.length" @click="selectAll">Hammasini belgilash</BaseButton>
         <BaseButton :loading="bulkBusy" @click="bulkOpen = true">Amalni tanlash</BaseButton>
      </div>
      <AdminSheet :open="bulkOpen" title="Tanlanganlar bilan nima qilinsin?" :subtitle="`${selection.count.value} ta e'lon`" @close="bulkOpen = false">
         <ul class="adm-actions">
            <template v-if="filters.status === 'deleted'">
               <li><button type="button" @click="runBulk('restore')"><RotateCcw class="size-4.5" />Tiklash</button></li>
            </template>
            <template v-else>
               <li><button type="button" @click="runBulk('activate')"><Play class="size-4.5" />Faollashtirish</button></li>
               <li><button type="button" @click="runBulk('deactivate')"><Pause class="size-4.5" />To'xtatish</button></li>
               <li><button type="button" @click="runBulk('resolve')"><CheckCheck class="size-4.5" />Shikoyatlarni yopish</button></li>
               <li><button type="button" @click="askBulkArchive"><Archive class="size-4.5" />Arxivlash</button></li>
            </template>
         </ul>
      </AdminSheet>

      <!-- Bosilgan e'lon: ro'yxat joyida qoladi -->
      <AdminSheet
         :open="openProduct !== null"
         :title="openProduct?.title ?? ''"
         :subtitle="openProduct ? joinParts(`#${openProduct.id}`, statusNote(openProduct) || 'Faol', timeAgo(openProduct.created_at)) : ''"
         @close="openId = null"
      >
         <template v-if="openProduct">
            <p v-if="error" class="adm-alert" role="alert">{{ error }}</p>

            <!-- Shikoyatlar birinchi: admin aynan shu sababdan ochgan bo'lishi mumkin -->
            <section v-if="openProduct.open_reports?.length" class="adm-section">
               <header class="adm-section-head">
                  <h2>Shikoyatlar</h2>
                  <button type="button" class="adm-link" :disabled="busyId === openProduct.id" @click="resolveReports(openProduct)">Yopish</button>
               </header>
               <ul class="adm-list">
                  <li v-for="report in openProduct.open_reports" :key="report.id" class="adm-row">
                     <span class="adm-row-main">
                        <span class="adm-row-title is-wrap">{{ report.reason_label }}<template v-if="report.comment">: {{ report.comment }}</template></span>
                        <span class="adm-row-meta">{{ joinParts(report.user?.name ?? "Foydalanuvchi", timeAgo(report.created_at)) }}</span>
                     </span>
                  </li>
               </ul>
            </section>

            <AdminStats
               :items="[
                  { key: 'views', label: 'Ko\'rildi', value: openProduct.views_count ?? 0 },
                  { key: 'phone', label: 'Qo\'ng\'iroq', value: openProduct.phone_clicks ?? 0 },
                  { key: 'telegram', label: 'Telegram', value: openProduct.telegram_clicks ?? 0 },
                  { key: 'favorites', label: 'Sevimli', value: openProduct.favorites_count ?? 0 },
               ]"
            />

            <div v-if="openProduct.images?.length" class="adm-photos">
               <a v-for="image in openProduct.images" :key="image.id" :href="imageUrl(image.src)" target="_blank" rel="noopener">
                  <img :src="imageUrl(image.thumb_src || image.src)" alt="" loading="lazy" />
               </a>
            </div>

            <p v-if="openProduct.description" class="adm-text">{{ openProduct.description }}</p>

            <dl class="adm-facts">
               <div>
                  <dt>Muallif</dt>
                  <dd>
                     {{ openProduct.user?.name ?? "Yo'q" }}
                     <span v-if="openProduct.user?.blocked_at" class="adm-mark is-danger">bloklangan</span>
                  </dd>
               </div>
               <div v-if="openProduct.phone">
                  <dt>Telefon</dt>
                  <dd><a :href="`tel:${openProduct.phone}`">{{ openProduct.phone }}</a></dd>
               </div>
               <div><dt>Narx</dt><dd>{{ formatProductPrice(openProduct.price, openProduct.price_type) }}</dd></div>
               <div><dt>Kategoriya</dt><dd>{{ openProduct.category?.name ?? "Kategoriyasiz" }}</dd></div>
               <div><dt>Hudud</dt><dd>{{ openProduct.district?.name ?? "Butun viloyat" }}</dd></div>
               <div v-for="value in openProduct.parameter_values" :key="value.id">
                  <dt>{{ value.parameter?.title }}</dt>
                  <dd>{{ value.value }} {{ value.parameter?.unit }}</dd>
               </div>
               <div v-if="openProduct.is_bot">
                  <dt>Manba</dt>
                  <dd>{{ openProduct.source_channel ? `@${openProduct.source_channel.replace(/^@/, "")}` : "AI" }}</dd>
               </div>
               <div><dt>Joylangan</dt><dd>{{ formatDateTime(openProduct.created_at) }}</dd></div>
               <div>
                  <dt>Muddati</dt>
                  <dd>{{ openProduct.is_permanent ? "Muddatsiz" : openProduct.expires_at ? formatDateTime(openProduct.expires_at) : "Belgilanmagan" }}</dd>
               </div>
            </dl>

            <div v-if="!openProduct.deleted_at" class="adm-field">
               <span>Muddatni o'zgartirish</span>
               <FieldSelect
                  :key="`${openProduct.id}-${openProduct.expires_at}`"
                  placeholder="Yangi muddatni tanlang"
                  :options="EXPIRY_OPTIONS"
                  :disabled="busyId === openProduct.id"
                  @change="(value: string) => changeExpiry(openProduct!, value)"
               />
            </div>

            <ul class="adm-actions">
               <li>
                  <a :href="`/product/${openProduct.id}`" target="_blank" rel="noopener"><ExternalLink class="size-4.5" />Ilovada ochish</a>
               </li>
               <li v-if="!openProduct.is_bot && openProduct.user">
                  <button type="button" @click="messageTarget = openProduct"><MessageSquare class="size-4.5" />Muallifga xabar yozish</button>
               </li>
               <li v-if="openProduct.user && filters.user_id !== String(openProduct.user.id)">
                  <button type="button" @click="showOnly({ user_id: String(openProduct.user.id), user_name: openProduct.user.name })">
                     <UserRound class="size-4.5" />Muallifning boshqa e'lonlari
                  </button>
               </li>
               <li v-if="openProduct.phone && openProduct.same_phone_count">
                  <button type="button" @click="showOnly({ search: openProduct.phone })">
                     <Copy class="size-4.5" />Shu raqamli yana {{ openProduct.same_phone_count }} ta e'lon
                  </button>
               </li>
               <li v-if="openProduct.phone">
                  <button type="button" @click="askBlockContact(openProduct)"><Ban class="size-4.5" />{{ openProduct.phone }} ni taqiqlash</button>
               </li>
               <li v-if="openProduct.deleted_at">
                  <button type="button" @click="askForceDelete(openProduct)"><Trash2 class="size-4.5" />Butunlay o'chirish</button>
               </li>
               <li v-else>
                  <button type="button" @click="askArchive(openProduct)"><Archive class="size-4.5" />Arxivlash</button>
               </li>
            </ul>
         </template>

         <template v-if="openProduct" #actions>
            <BaseButton v-if="openProduct.deleted_at" :loading="busyId === openProduct.id" @click="restore(openProduct)">Tiklash</BaseButton>
            <template v-else>
               <BaseButton severity="secondary" :loading="busyId === openProduct.id" @click="changeStatus(openProduct)">
                  {{ openProduct.is_active ? "To'xtatish" : "Faollashtirish" }}
               </BaseButton>
               <BaseButton @click="editId = openProduct.id">Tahrirlash</BaseButton>
            </template>
         </template>
      </AdminSheet>

      <AdminProductEditDrawer :product-id="editId" @close="editId = null" @saved="onEdited" />
      <AdminMessageDialog
         :open="messageTarget !== null"
         :recipient="messageTarget?.user ?? null"
         :product="messageTarget"
         @close="messageTarget = null"
         @sent="(text) => (notice = text)"
      />
      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useRoute } from "vue-router";
import {
   Archive,
   Ban,
   Check,
   CheckCheck,
   Copy,
   ExternalLink,
   MessageSquare,
   Pause,
   Play,
   RotateCcw,
   Trash2,
   UserRound,
} from "lucide-vue-next";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminFilters from "@admin/components/AdminFilters.vue";
import AdminMessageDialog from "@admin/components/AdminMessageDialog.vue";
import AdminOptions from "@admin/components/AdminOptions.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminPager, { type PageMeta } from "@admin/components/AdminPager.vue";
import AdminProductEditDrawer from "@admin/components/AdminProductEditDrawer.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminStats from "@admin/components/AdminStats.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminRepo from "@admin/entities/AdminRepo";
import { isValidKey, relativeLabel } from "@admin/modules/dates";
import { errorMessage } from "@admin/modules/errors";
import { joinParts, joinTail, num } from "@admin/modules/format";
import { useRowSelection } from "@admin/modules/useRowSelection";
import { useUrlFilters } from "@admin/modules/useUrlFilters";
import BaseButton from "@shared/ui/BaseButton.vue";
import FieldSelect from "@shared/ui/FieldSelect.vue";
import { useCategory } from "@shared/entities/Category/useCategory";
import { useCity } from "@shared/entities/District/useCity";
import { formatDateTime, formatProductPrice, timeAgo, type PriceType } from "@shared/modules/formatters";
import type { ICategory } from "@shared/types";

type Named = { id: number; name: string };
type AdminProduct = {
   id: number;
   title: string;
   description: string | null;
   price: number | null;
   price_type: PriceType | null;
   phone: string | null;
   is_active: boolean;
   is_bot: boolean;
   is_permanent: boolean;
   source_channel: string | null;
   created_at: string;
   expires_at: string | null;
   deleted_at: string | null;
   views_count: number | null;
   phone_clicks: number | null;
   telegram_clicks: number | null;
   favorites_count: number | null;
   same_phone_count?: number;
   open_reports_count?: number;
   open_reports?: { id: number; reason_label: string; comment: string | null; created_at: string; user: Named | null }[];
   user: (Named & { username: string | null; blocked_at: string | null }) | null;
   category: Named | null;
   district: Named | null;
   images?: { id: number; src: string; thumb_src: string | null }[];
   parameter_values?: { id: number; value: string; parameter?: { title: string; unit: string | null } }[];
};

const SOURCES = [
   { value: "", label: "Hammasi" },
   { value: "user", label: "Odamlar" },
   { value: "bot", label: "AI (kanallardan)" },
];
const SORTS = [
   { value: "", label: "Yangilari" },
   { value: "views", label: "Ko'p ko'rilgan" },
   { value: "reports", label: "Ko'p shikoyat" },
];
const EXPIRY_OPTIONS = [
   ...[1, 3, 7, 15, 30, 60, 90, 180, 365].map((days) => ({ value: String(days), label: `Bugundan ${days} kun` })),
   { value: "permanent", label: "Muddatsiz" },
   { value: "category", label: "Kategoriya muddati bo'yicha" },
];

/* ---------- Filtrlar (URL'da) ---------- */

const oneOf = (options: { value: string }[]) => (value: string) => options.some((option) => option.value === value);
const NO_FILTERS = { is_bot: "", sort: "", duplicates: "", category_id: "", district_id: "", user_id: "", user_name: "", date: "" };
const { filters, set } = useUrlFilters(
   { search: "", status: "all", ...NO_FILTERS },
   { is_bot: oneOf(SOURCES), sort: oneOf(SORTS), date: isValidKey },
);

const counts = ref<{ reported?: number; duplicates?: number }>({});
const statusTabs = computed(() => [
   { value: "all", label: "Hammasi" },
   { value: "active", label: "Faol" },
   { value: "reported", label: "Shikoyat", count: counts.value.reported },
   { value: "expired", label: "Tugagan" },
   { value: "deleted", label: "Arxiv" },
]);

const categoryStore = useCategory();
const cityStore = useCity();

/** Kategoriyalar daraxti bitta ro'yxatda: ichki bo'limlar chekinish bilan */
const categoryOptions = computed(() => {
   const options: { label: string; value: string }[] = [{ label: "Barcha kategoriyalar", value: "" }];
   const walk = (nodes: ICategory[] | undefined, depth: number) => {
      for (const node of nodes ?? []) {
         options.push({ label: `${"\u00a0\u00a0\u00a0".repeat(depth)}${node.name}`, value: String(node.id) });
         walk(node.children, depth + 1);
      }
   };
   walk(categoryStore.parentCategories as ICategory[] | undefined, 0);
   return options;
});
const districtOptions = computed(() => [
   { label: "Barcha hududlar", value: "" },
   { label: "Butun viloyat", value: "none" },
   ...(cityStore.cities ?? []).map((city) => ({ label: city.name, value: String(city.id) })),
]);

const labelOf = (options: { value: string; label: string }[], value: string) =>
   options.find((option) => option.value === value)?.label.trim() ?? value;

const tags = computed(() => {
   const f = filters.value;
   const list: { key: keyof typeof NO_FILTERS; label: string }[] = [];
   if (f.user_id) list.push({ key: "user_id", label: `Muallif: ${f.user_name || `#${f.user_id}`}` });
   if (f.date) list.push({ key: "date", label: `${relativeLabel(f.date)} joylangan` });
   if (f.category_id) list.push({ key: "category_id", label: labelOf(categoryOptions.value, f.category_id) });
   if (f.district_id) list.push({ key: "district_id", label: labelOf(districtOptions.value, f.district_id) });
   if (f.is_bot) list.push({ key: "is_bot", label: labelOf(SOURCES, f.is_bot) });
   if (f.duplicates) list.push({ key: "duplicates", label: "Raqami takrorlangan" });
   if (f.sort) list.push({ key: "sort", label: labelOf(SORTS, f.sort) });
   return list;
});
const removeTag = (key: string) => set(key === "user_id" ? { user_id: "", user_name: "" } : { [key]: "" });

/** Boshqa filtrlarsiz faqat shu muallif yoki raqamning e'lonlari (har qanday holatda, arxiv ham) */
function showOnly(changes: { search?: string; user_id?: string; user_name?: string }) {
   openId.value = null;
   set({ ...NO_FILTERS, search: "", status: "all", ...changes });
}

/* ---------- Ro'yxat ---------- */

const products = ref<AdminProduct[]>([]);
const pagination = ref<PageMeta | null>(null);
const loading = ref(true);
const error = ref("");
const notice = ref("");

async function load(page = 1) {
   loading.value = true;
   error.value = "";
   const f = filters.value;
   try {
      const { data } = await AdminRepo.products({
         page,
         status: f.status,
         sort: f.sort || undefined,
         is_bot: f.is_bot || undefined,
         search: f.search || undefined,
         user_id: f.user_id || undefined,
         category_id: f.category_id || undefined,
         district_id: f.district_id || undefined,
         duplicates: f.duplicates || undefined,
         date: f.date || undefined,
      });
      products.value = data.data;
      counts.value = data.counts ?? {};
      pagination.value = { current_page: data.current_page, last_page: data.last_page, total: data.total };
      selection.stop();
   } catch (exception) {
      console.error("Admin e'lonlari yuklanmadi.", exception);
      error.value = "E'lonlar ro'yxatini yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}
const reload = () => load(pagination.value?.current_page ?? 1);
watch(filters, () => load(1));

const contacts = (product: AdminProduct) => (product.phone_clicks ?? 0) + (product.telegram_clicks ?? 0);
/** Odatiy holat (faol) yozilmaydi — faqat istisno */
const statusNote = (product: AdminProduct) => (product.deleted_at ? "Arxivda" : product.is_active ? "" : "Tugagan");
const imageUrl = (src: string) => (src.startsWith("http") ? src : `/storage/${src.replace(/^\/+/, "")}`);

/* ---------- Bitta e'lon ---------- */

// ?open=ID — bosh sahifadan kelganda shu e'lon darhol ochiladi
const openId = ref<number | null>(Number(useRoute().query.open) || null);
// Ro'yxat yangilansa (amal bajarilgach) oynada ham yangi ma'lumot ko'rinadi
const openProduct = computed(() => products.value.find((product) => product.id === openId.value) ?? null);
const busyId = ref<number | null>(null);
const editId = ref<number | null>(null);
const messageTarget = ref<AdminProduct | null>(null);
const confirm = ref<ConfirmState | null>(null);

async function act(product: AdminProduct, action: () => Promise<unknown>, success: string, failure: string) {
   busyId.value = product.id;
   error.value = "";
   notice.value = "";
   try {
      await action();
      await reload();
      notice.value = success;
   } catch (exception) {
      console.error(failure, exception);
      error.value = errorMessage(exception, failure);
   } finally {
      busyId.value = null;
   }
}

function onEdited(message: string) {
   notice.value = message;
   reload();
}

function changeStatus(product: AdminProduct) {
   const next = product.is_active ? "inactive" : "active";
   return act(
      product,
      () => AdminRepo.updateProductStatus(product.id, next),
      next === "active" ? "E'lon faollashtirildi va lenta boshiga chiqdi." : "E'lon to'xtatildi.",
      "E'lon holatini o'zgartirib bo'lmadi.",
   );
}

function changeExpiry(product: AdminProduct, value: string) {
   if (!value) return;
   const duration = value === "permanent" || value === "category" ? value : "days";
   return act(
      product,
      () => AdminRepo.updateProductExpiry(product.id, duration, duration === "days" ? Number(value) : undefined),
      value === "permanent" ? "E'lon endi muddatsiz." : "E'lon muddati yangilandi.",
      "Muddatni o'zgartirib bo'lmadi.",
   );
}

const resolveReports = (product: AdminProduct) =>
   act(product, () => AdminRepo.resolveReports(product.id), "Shikoyatlar yopildi.", "Shikoyatlarni yopib bo'lmadi.");

const restore = (product: AdminProduct) =>
   act(product, () => AdminRepo.restoreProduct(product.id), "E'lon arxivdan tiklandi.", "E'lonni tiklab bo'lmadi.");

function askArchive(product: AdminProduct) {
   confirm.value = {
      title: "E'lonni arxivlash",
      description: product.title,
      note: "E'lon ilovada ko'rinmaydi, kanaldagi posti o'chadi, shikoyatlari yopiladi. Arxivdan qayta tiklash mumkin.",
      confirmText: "Arxivlash",
      danger: true,
      run: () => act(product, () => AdminRepo.deleteProduct(product.id), "E'lon arxivga ko'chirildi.", "E'lonni arxivlab bo'lmadi."),
   };
}

function askBlockContact(product: AdminProduct) {
   confirm.value = {
      title: `${product.phone} taqiqlansinmi?`,
      note: "Bu raqam bilan ilovada e'lon qo'yib bo'lmaydi, AI ham kanallardan olmaydi. Keyin Sozlama, Taqiqlangan raqamlar ichida taqiqdan chiqarish mumkin.",
      input: "Sababi (ixtiyoriy), masalan: firibgar",
      checkbox: "Shu raqamli e'lonlarni arxivlash",
      confirmText: "Taqiqlash",
      danger: true,
      run: ({ checked, text }) =>
         act(
            product,
            () => AdminRepo.blockContact({ contact: product.phone ?? "", reason: text, archive_products: checked }),
            `${product.phone} taqiqlandi.`,
            "Raqamni taqiqlab bo'lmadi.",
         ),
   };
}

function askForceDelete(product: AdminProduct) {
   confirm.value = {
      title: "Butunlay o'chirish",
      description: product.title,
      note: "E'lon va uning rasmlari serverdan o'chiriladi. Bu amalni ortga qaytarib bo'lmaydi.",
      confirmText: "Butunlay o'chirish",
      danger: true,
      run: () => act(product, () => AdminRepo.forceDeleteProduct(product.id), "E'lon butunlay o'chirildi.", "E'lonni o'chirib bo'lmadi."),
   };
}

/* ---------- Tanlanganlar ---------- */

const selection = useRowSelection((id) => (openId.value = id));
const bulkOpen = ref(false);
const bulkBusy = ref(false);
type BulkAction = Parameters<typeof AdminRepo.bulkProducts>[1];

const selectAll = () => (selection.selected.value = products.value.map((product) => product.id));

async function runBulk(action: BulkAction) {
   bulkOpen.value = false;
   bulkBusy.value = true;
   error.value = "";
   notice.value = "";
   try {
      const { data } = await AdminRepo.bulkProducts(selection.selected.value, action);
      await reload();
      notice.value = data.message;
   } catch (exception) {
      console.error("Ommaviy amal bajarilmadi.", exception);
      error.value = errorMessage(exception, "Amalni bajarib bo'lmadi.");
   } finally {
      bulkBusy.value = false;
   }
}

function askBulkArchive() {
   bulkOpen.value = false;
   confirm.value = {
      title: "Tanlanganlarni arxivlash",
      description: `${selection.count.value} ta e'lon`,
      note: "E'lonlar ilovada ko'rinmaydi, kanaldagi postlari o'chadi, shikoyatlari yopiladi. Arxivdan qayta tiklash mumkin.",
      confirmText: "Arxivlash",
      danger: true,
      run: () => runBulk("archive"),
   };
}

onMounted(() => {
   load();
   // Filtr ro'yxatlari (tahrirlash formasi ham shulardan foydalanadi)
   if (!categoryStore.parentCategories) {
      categoryStore.getParentCategories().catch((exception) => console.error("Kategoriyalar yuklanmadi.", exception));
   }
   if (!cityStore.cities?.length) {
      cityStore.getCities().catch((exception) => console.error("Hududlar yuklanmadi.", exception));
   }
});
</script>
