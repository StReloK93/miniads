<template>
   <AdminPage :error="openUser ? '' : error" :retry="reload" :notice="notice">
      <div class="adm-toolbar">
         <AdminFilters
            :search="filters.search"
            placeholder="Ism, @username yoki telefon"
            :tags="tags"
            :total="pagination?.total"
            @update:search="(search) => set({ search })"
            @remove="(key) => set({ [key]: '' })"
            @clear="set(NO_FILTERS)"
         >
            <AdminOptions
               label="Kanal va bot"
               :model-value="filters.subscription"
               :options="withCounts(SUBSCRIPTIONS, subscriptionCounts)"
               @update:model-value="(subscription) => set({ subscription })"
            />
            <AdminOptions
               label="Necha kun kirgan"
               :model-value="filters.visits"
               :options="withCounts(VISITS, visitCounts)"
               @update:model-value="(visits) => set({ visits })"
            />
            <AdminOptions
               label="E'lon qo'ymaganlar"
               :model-value="segmentInFilter"
               :options="withCounts(PASSIVE_SEGMENTS, segmentCounts)"
               @update:model-value="(segment) => set({ segment })"
            />
            <AdminOptions label="Kim" :model-value="filters.role" :options="ROLES" @update:model-value="(role) => set({ role })" />
            <AdminOptions label="Tartib" :model-value="filters.sort" :options="SORTS" @update:model-value="(sort) => set({ sort })" />
         </AdminFilters>
         <AdminTabs :model-value="filters.segment" :tabs="SEGMENT_TABS" @update:model-value="(segment) => set({ segment })" />
      </div>

      <section class="adm-section">
         <header v-if="users.length" class="adm-list-head">
            <span>{{ num(pagination?.total) }} kishi</span>
            <span v-if="filters.segment === 'loyal'">3 kundan ko'p kirgan, kecha yoki bugun ham bor</span>
         </header>

         <AdminSkeleton v-if="loading && !users.length" />
         <p v-else-if="!users.length" class="adm-empty">Bunday odam yo'q.</p>
         <div v-else class="adm-table" :class="{ 'is-loading': loading }" style="--cols: minmax(0, 1fr) 120px 110px 70px 90px 110px">
            <div class="adm-table-head">
               <span>Ism</span><span>Shahar</span><span>Obuna</span><span class="is-num">E'lon</span>
               <span class="is-num">Kirgan</span><span class="is-num">Oxirgi marta</span>
            </div>
            <ul class="adm-list">
               <li v-for="user in users" :key="user.id">
                  <button type="button" class="adm-row" @click="openId = user.id">
                     <span class="adm-row-main">
                        <span class="adm-row-title">{{ user.name }}</span>
                        <span class="adm-row-meta">
                           <span v-if="user.blocked_at" class="adm-mark is-danger">Bloklangan </span>
                           <span v-if="user.role === 'admin'" class="adm-mark">Admin </span>
                           {{ user.username ? `@${user.username}` : ""
                           }}<span class="adm-cell-phone">{{ phoneMeta(user) }}</span>
                        </span>
                     </span>
                     <span class="adm-row-end adm-cell-phone">{{ lastSeen(user) }}<br />{{ subscriptionLabel(user) }}</span>
                     <span class="adm-cell-wide">{{ user.active_district?.name ?? "" }}</span>
                     <span class="adm-cell-wide">{{ subscriptionLabel(user) }}</span>
                     <span class="adm-cell-wide is-num">{{ user.products_count || "" }}</span>
                     <span class="adm-cell-wide is-num">{{ user.visit_days ? `${user.visit_days} kun` : "" }}</span>
                     <span class="adm-cell-wide is-num">{{ lastSeen(user) }}</span>
                  </button>
               </li>
            </ul>
         </div>
         <AdminPager :meta="pagination" :loading="loading" @go="load" />
      </section>

      <AdminSheet
         :open="openUser !== null"
         :title="openUser?.name ?? ''"
         :subtitle="openUser ? joinParts(openUser.username && `@${openUser.username}`, openUser.role === 'admin' && 'admin') : ''"
         @close="openId = null"
      >
         <template v-if="openUser">
            <p v-if="error" class="adm-alert" role="alert">{{ error }}</p>
            <p v-if="openUser.blocked_at" class="adm-alert">Bloklangan: {{ formatDateTime(openUser.blocked_at) }}</p>

            <dl class="adm-facts">
               <div v-if="openUser.phone">
                  <dt>Telefon</dt>
                  <dd><a :href="`tel:${openUser.phone}`">{{ openUser.phone }}</a></dd>
               </div>
               <div><dt>Shahar</dt><dd>{{ openUser.active_district?.name ?? "Tanlanmagan" }}</dd></div>
               <div>
                  <dt>E'lonlari</dt>
                  <dd>{{ openUser.products_count ? `${openUser.products_count} ta, ${openUser.active_products_count ?? 0} tasi faol` : "Yo'q" }}</dd>
               </div>
               <div>
                  <dt>Kanal</dt>
                  <dd>{{ openUser.channel_ids?.length ? channelNames(openUser) : openUser.channels_checked_at ? "A'zo emas" : "Tekshirilmagan" }}</dd>
               </div>
               <div><dt>Bot</dt><dd>{{ openUser.bot_can_message ? "Xabar oladi" : "Xabar yuborib bo'lmaydi" }}</dd></div>
               <div><dt>Ilovaga kirgan</dt><dd>{{ openUser.visit_days ? `${openUser.visit_days} kun` : "Ma'lumot yo'q" }}</dd></div>
               <div><dt>Oxirgi marta</dt><dd>{{ openUser.last_active_at ? formatDateTime(openUser.last_active_at) : "Kirmagan" }}</dd></div>
               <div><dt>Ro'yxatdan o'tgan</dt><dd>{{ formatDateTime(openUser.created_at) }}</dd></div>
               <div v-if="openUser.telegram_user_id"><dt>Telegram ID</dt><dd>{{ openUser.telegram_user_id }}</dd></div>
            </dl>

            <ul class="adm-actions">
               <li>
                  <button type="button" @click="journeyUserId = openUser.id"><Route class="size-4.5" />Ilovada nima qilgani</button>
               </li>
               <li v-if="openUser.products_count">
                  <button type="button" @click="openProducts(openUser)"><FileText class="size-4.5" />E'lonlarini ko'rish</button>
               </li>
               <li v-if="openUser.telegram_user_id">
                  <button type="button" :disabled="checkingId === openUser.id" @click="checkChannels(openUser)">
                     <RefreshCw class="size-4.5" :class="{ 'animate-spin': checkingId === openUser.id }" />Kanal a'zoligini tekshirish
                  </button>
               </li>
               <template v-if="openUser.id !== currentUserId">
                  <li>
                     <button type="button" :disabled="busyId === openUser.id" @click="askRole(openUser)">
                        <ShieldCheck class="size-4.5" />{{ openUser.role === "admin" ? "Adminlikdan olish" : "Admin qilish" }}
                     </button>
                  </li>
                  <li v-if="openUser.blocked_at">
                     <button type="button" :disabled="busyId === openUser.id" @click="unblock(openUser)">
                        <Unlock class="size-4.5" />Blokdan chiqarish
                     </button>
                  </li>
                  <li v-else-if="openUser.role !== 'admin'">
                     <button type="button" @click="askBlock(openUser)"><Ban class="size-4.5" />Bloklash</button>
                  </li>
               </template>
            </ul>
         </template>

         <template v-if="openUser && (telegramLink(openUser) || openUser.id !== currentUserId)" #actions>
            <a v-if="telegramLink(openUser)" :href="telegramLink(openUser)" target="_blank" rel="noopener" class="grid">
               <BaseButton severity="secondary" tabindex="-1">Telegramda ochish</BaseButton>
            </a>
            <BaseButton v-if="openUser.id !== currentUserId" @click="messageTarget = openUser">Xabar yozish</BaseButton>
         </template>
      </AdminSheet>

      <AdminMessageDialog :open="messageTarget !== null" :recipient="messageTarget" @close="messageTarget = null" @sent="(text) => (notice = text)" />
      <AdminUserJourney :user-id="journeyUserId" @close="journeyUserId = null" />
      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { Ban, FileText, RefreshCw, Route, ShieldCheck, Unlock } from "lucide-vue-next";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminFilters from "@admin/components/AdminFilters.vue";
import AdminMessageDialog from "@admin/components/AdminMessageDialog.vue";
import AdminOptions from "@admin/components/AdminOptions.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminPager, { type PageMeta } from "@admin/components/AdminPager.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminUserJourney from "@admin/components/AdminUserJourney.vue";
import AdminRepo from "@admin/entities/AdminRepo";
import { isValidKey, relativeLabel } from "@admin/modules/dates";
import { errorMessage } from "@admin/modules/errors";
import { joinParts, num } from "@admin/modules/format";
import { useUrlFilters } from "@admin/modules/useUrlFilters";
import { useAuth } from "@shared/store/useAuth";
import BaseButton from "@shared/ui/BaseButton.vue";
import { formatDateTime, timeAgo } from "@shared/modules/formatters";

type UserItem = {
   id: number;
   name: string;
   username: string | null;
   telegram_user_id: number | null;
   phone?: string | null;
   /** Bot unga xabar yubora oladi */
   bot_can_message?: boolean;
   /** A'zo bo'lgan kanallar (config'dagi chat id) */
   channel_ids?: string[];
   /** Kanal a'zoligi oxirgi marta qachon tekshirilgan; null — hali tekshirilmagan */
   channels_checked_at?: string | null;
   role: "user" | "admin";
   products_count: number;
   active_products_count?: number;
   active_district?: { id: number; name: string } | null;
   created_at?: string;
   last_active_at?: string | null;
   blocked_at?: string | null;
   /** Ilovaga kirgan kunlar soni (bir kunda necha marta ochgani ahamiyatsiz) */
   visit_days: number;
};
type Option = { value: string; label: string };

/* ---------- Filtrlar (URL'da) ---------- */

const SEGMENT_TABS: Option[] = [
   { value: "", label: "Hammasi" },
   { value: "today", label: "Bugun" },
   { value: "loyal", label: "Sodiq" },
   { value: "posters", label: "E'lon qo'ygan" },
];
const PASSIVE_SEGMENTS: Option[] = [
   { value: "", label: "Farqi yo'q" },
   { value: "city_only", label: "Faqat shahar tanlagan" },
   { value: "idle", label: "Hech narsa qilmagan" },
];
// Eski havolalar uchun (?segment=bot)
const BOT_SEGMENT: Option = { value: "bot", label: "Bot yoza oladi" };
const SUBSCRIPTIONS: Option[] = [
   { value: "", label: "Farqi yo'q" },
   { value: "both", label: "Kanal va bot" },
   { value: "channel_only", label: "Faqat kanal" },
   { value: "bot_only", label: "Faqat bot" },
   { value: "none", label: "Hech biri" },
];
const VISITS: Option[] = [
   { value: "", label: "Farqi yo'q" },
   { value: "once", label: "Faqat bir kun" },
   { value: "returning", label: "Qayta kirgan" },
];
const ROLES: Option[] = [
   { value: "", label: "Hammasi" },
   { value: "user", label: "Oddiy" },
   { value: "admin", label: "Adminlar" },
   { value: "blocked", label: "Bloklanganlar" },
];
const SORTS: Option[] = [
   { value: "", label: "Yangi qo'shilgan" },
   { value: "active", label: "Oxirgi kirgan" },
   { value: "visits", label: "Ko'p kirgan" },
];

const oneOf = (options: Option[]) => (value: string) => options.some((option) => option.value === value);
const labelOf = (options: Option[], value: string) => options.find((option) => option.value === value)?.label ?? value;
const withCounts = (options: Option[], counts: Record<string, number>) =>
   options.map((option) => (option.value ? { ...option, count: counts[option.value] } : option));

const NO_FILTERS = { subscription: "", visits: "", role: "", sort: "", date: "", segment: "" };
const { filters, set } = useUrlFilters(
   { search: "", ...NO_FILTERS },
   {
      segment: oneOf([...SEGMENT_TABS, ...PASSIVE_SEGMENTS, BOT_SEGMENT]),
      subscription: oneOf(SUBSCRIPTIONS),
      visits: oneOf(VISITS),
      role: oneOf(ROLES),
      sort: oneOf(SORTS),
      date: isValidKey,
   },
);

const isPassive = (segment: string) => Boolean(segment) && oneOf(PASSIVE_SEGMENTS)(segment);
const segmentInFilter = computed(() => (isPassive(filters.value.segment) ? filters.value.segment : ""));

const tags = computed(() => {
   const f = filters.value;
   const list: { key: string; label: string }[] = [];
   if (f.date) list.push({ key: "date", label: `${relativeLabel(f.date)} qo'shilgan` });
   if (isPassive(f.segment)) list.push({ key: "segment", label: labelOf(PASSIVE_SEGMENTS, f.segment) });
   if (f.segment === BOT_SEGMENT.value) list.push({ key: "segment", label: BOT_SEGMENT.label });
   if (f.subscription) list.push({ key: "subscription", label: f.subscription === "none" ? "Kanal va botda yo'q" : labelOf(SUBSCRIPTIONS, f.subscription) });
   if (f.visits) list.push({ key: "visits", label: labelOf(VISITS, f.visits) });
   if (f.role) list.push({ key: "role", label: labelOf(ROLES, f.role) });
   if (f.sort) list.push({ key: "sort", label: labelOf(SORTS, f.sort) });
   return list;
});

const subscriptionCounts = ref<Record<string, number>>({});
const segmentCounts = ref<Record<string, number>>({});
const visitCounts = ref<Record<string, number>>({});

/* ---------- Ro'yxat ---------- */

const router = useRouter();
const currentUserId = useAuth().user?.id ?? 0;
const users = ref<UserItem[]>([]);
const channels = ref<{ id: string; title: string }[]>([]);
const pagination = ref<PageMeta | null>(null);
const loading = ref(true);
const error = ref("");
const notice = ref("");

async function load(page = 1) {
   loading.value = true;
   error.value = "";
   try {
      const active = Object.fromEntries(Object.entries(filters.value).filter(([, value]) => value));
      const { data } = await AdminRepo.users({ page, ...active });
      users.value = data.data;
      channels.value = data.channels ?? [];
      subscriptionCounts.value = data.subscription_counts ?? {};
      segmentCounts.value = data.segment_counts ?? {};
      visitCounts.value = { once: data.visit_summary?.once ?? 0, returning: data.visit_summary?.returning ?? 0 };
      pagination.value = { current_page: data.current_page, last_page: data.last_page, total: data.total };
   } catch (exception) {
      console.error("Foydalanuvchilarni yuklab bo'lmadi.", exception);
      error.value = "Ro'yxatni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}
const reload = () => load(pagination.value?.current_page ?? 1);
watch(filters, () => load(1));
onMounted(() => load());

const lastSeen = (user: UserItem) => (user.last_active_at ? timeAgo(user.last_active_at) : "Kirmagan");
const subscriptionLabel = (user: UserItem) => joinParts(user.channel_ids?.length ? "kanal" : "", user.bot_can_message ? "bot" : "");
/** Telefonda ism ostida: "@username, Navoiy, 3 ta e'lon" */
function phoneMeta(user: UserItem) {
   const rest = joinParts(user.active_district?.name, user.products_count ? `${user.products_count} ta e'lon` : "");
   return user.username && rest ? `, ${rest}` : rest;
}

/* ---------- Bitta odam ---------- */

// ?open=ID — bosh sahifadan kelganda shu odam darhol ochiladi
const openId = ref<number | null>(Number(useRoute().query.open) || null);
const openUser = computed(() => users.value.find((user) => user.id === openId.value) ?? null);
const busyId = ref<number | null>(null);
const checkingId = ref<number | null>(null);
const journeyUserId = ref<number | null>(null);
const messageTarget = ref<UserItem | null>(null);
const confirm = ref<ConfirmState | null>(null);

function telegramLink(user: UserItem): string | undefined {
   if (user.username) return `https://t.me/${user.username}`;
   return user.telegram_user_id ? `tg://user?id=${user.telegram_user_id}` : undefined;
}

const channelNames = (user: UserItem) =>
   (user.channel_ids ?? []).map((id) => channels.value.find((channel) => channel.id === id)?.title ?? id).join(", ");

function openProducts(user: UserItem) {
   router.push({ name: "admin-products", query: { user_id: user.id, user_name: user.name } });
}

async function checkChannels(user: UserItem) {
   checkingId.value = user.id;
   error.value = "";
   notice.value = "";
   try {
      const { data } = await AdminRepo.checkUserChannels(user.id);
      user.channel_ids = data.channel_ids;
      user.channels_checked_at = data.channels_checked_at;
      notice.value = data.message;
   } catch (exception) {
      error.value = errorMessage(exception, "Kanal a'zoligini tekshirib bo'lmadi.");
   } finally {
      checkingId.value = null;
   }
}

async function act(user: UserItem, action: () => Promise<{ data?: { message?: string } }>, failure: string) {
   busyId.value = user.id;
   error.value = "";
   notice.value = "";
   try {
      const response = await action();
      await reload();
      notice.value = response.data?.message || "Saqlandi.";
   } catch (exception) {
      console.error(failure, exception);
      error.value = errorMessage(exception, failure);
   } finally {
      busyId.value = null;
   }
}

function askRole(user: UserItem) {
   const makeAdmin = user.role !== "admin";
   confirm.value = {
      title: makeAdmin ? "Admin qilish" : "Adminlikdan olish",
      description: user.name,
      note: makeAdmin
         ? "Bu odam admin panelga kira oladi: e'lonlar, odamlar va sozlamalarni boshqaradi."
         : "Bu odam admin panelga kira olmay qoladi.",
      confirmText: makeAdmin ? "Admin qilish" : "Huquqni olish",
      run: () => act(user, () => AdminRepo.updateUserRole(user.id, makeAdmin ? "admin" : "user"), "Rolni o'zgartirib bo'lmadi."),
   };
}

function askBlock(user: UserItem) {
   confirm.value = {
      title: "Bloklash",
      description: user.name,
      note: "E'lonlarni ko'ra oladi, lekin yangi e'lon joylay olmaydi va eskilarini tahrirlay olmaydi.",
      confirmText: "Bloklash",
      danger: true,
      checkbox: user.products_count ? "Hozirgi e'lonlarini ham arxivlash" : undefined,
      run: ({ checked }) => act(user, () => AdminRepo.blockUser(user.id, checked), "Bloklab bo'lmadi."),
   };
}

const unblock = (user: UserItem) => act(user, () => AdminRepo.unblockUser(user.id), "Blokdan chiqarib bo'lmadi.");
</script>
