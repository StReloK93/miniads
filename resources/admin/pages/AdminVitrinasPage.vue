<template>
   <AdminPage :error="openItem ? '' : error" :retry="load" :notice="notice">
      <AdminTabs :model-value="filters.status" :tabs="statusTabs" @update:model-value="(status) => set({ status })" />

      <section class="adm-section">
         <header class="adm-list-head">
            <span>{{ visible.length }} ta vitrina</span>
            <FieldSelect
               class="max-w-44"
               size="sm"
               :model-value="filters.type"
               :options="TYPE_OPTIONS"
               placeholder="Barcha turlar"
               @update:model-value="(type: string) => set({ type })"
            />
         </header>

         <AdminSkeleton v-if="loading" />
         <p v-else-if="!visible.length" class="adm-empty">{{ items.length ? "Bunday vitrina yo'q." : "Hali vitrina ochilmagan." }}</p>
         <ul v-else class="adm-list">
            <li v-for="item in visible" :key="item.id">
               <button type="button" class="adm-row" @click="openId = item.id">
                  <span class="adm-row-main">
                     <span class="adm-row-title">{{ item.name }}</span>
                     <span class="adm-row-meta">
                        <span v-if="item.status !== 'approved'" class="adm-mark" :class="STATUS_TONES[item.status as Status]">
                           {{ statusLabel(item.status) }},
                        </span>
                        {{ joinParts(typeLabel(item.type), item.district?.name ?? "Butun viloyat", item.user?.name) }}
                     </span>
                  </span>
                  <span class="adm-row-end"><b>{{ num(item.items_count) }}</b> mahsulot<br />{{ num(item.views_count) }} ko'rildi</span>
               </button>
            </li>
         </ul>
      </section>

      <AdminSheet
         :open="openItem !== null"
         :title="openItem?.name ?? ''"
         :subtitle="openItem ? joinParts(typeLabel(openItem.type), statusLabel(openItem.status).toLowerCase()) : ''"
         @close="openId = null"
      >
         <template v-if="openItem">
            <p v-if="error" class="adm-alert" role="alert">{{ error }}</p>
            <p v-if="openItem.status === 'pending'" class="adm-note">Tasdiqlanmaguncha ilovada ko'rinmaydi.</p>
            <p v-if="openItem.status === 'rejected'" class="adm-note">
               Ilovada ko'rinmaydi.<template v-if="openItem.reject_reason"> Sababi: {{ openItem.reject_reason }}</template>
            </p>
            <p v-if="openItem.description" class="adm-text">{{ openItem.description }}</p>

            <dl class="adm-facts">
               <div>
                  <dt>Egasi</dt>
                  <dd>
                     {{ openItem.user?.name ?? "Yo'q" }}
                     <a v-if="openItem.user?.username" :href="`https://t.me/${openItem.user.username}`" target="_blank" rel="noopener">
                        @{{ openItem.user.username }}
                     </a>
                  </dd>
               </div>
               <div v-if="openItem.phone">
                  <dt>Telefon</dt>
                  <dd><a :href="`tel:${openItem.phone}`">{{ openItem.phone }}</a></dd>
               </div>
               <div><dt>Hudud</dt><dd>{{ openItem.district?.name ?? "Butun viloyat" }}</dd></div>
               <div v-if="openItem.address"><dt>Manzil</dt><dd>{{ openItem.address }}</dd></div>
               <div><dt>Mahsulotlar</dt><dd>{{ num(openItem.items_count) }} ta</dd></div>
               <div><dt>Ko'rildi</dt><dd>{{ num(openItem.views_count) }}</dd></div>
               <div>
                  <dt>30 kunda bog'landi</dt>
                  <dd>{{ num(openItem.phone_clicks) }} qo'ng'iroq, {{ num(openItem.telegram_clicks) }} Telegram</dd>
               </div>
               <div><dt>Ishonchli belgisi</dt><dd>{{ openItem.is_verified ? "Bor" : "Yo'q" }}</dd></div>
            </dl>

            <ul class="adm-actions">
               <li><a :href="`/v/${openItem.slug}`" target="_blank" rel="noopener"><ExternalLink class="size-4.5" />Ilovada ochish</a></li>
               <li v-if="openItem.status === 'approved'">
                  <button type="button" :disabled="busyId === openItem.id" @click="update(openItem, { is_verified: !openItem.is_verified })">
                     <BadgeCheck class="size-4.5" />{{ openItem.is_verified ? "Ishonchli belgisini olish" : "Ishonchli belgisini berish" }}
                  </button>
               </li>
               <li v-if="openItem.status === 'approved'">
                  <button type="button" @click="askReject(openItem)"><CircleX class="size-4.5" />Ilovadan olib tashlash</button>
               </li>
               <li><button type="button" @click="askDelete(openItem)"><Trash2 class="size-4.5" />Butunlay o'chirish</button></li>
            </ul>
         </template>

         <template v-if="openItem && openItem.status !== 'approved'" #actions>
            <BaseButton v-if="openItem.status === 'pending'" severity="secondary" @click="askReject(openItem)">Rad etish</BaseButton>
            <BaseButton :loading="busyId === openItem.id" @click="update(openItem, { status: 'approved' })">Tasdiqlash</BaseButton>
         </template>
      </AdminSheet>

      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { BadgeCheck, CircleX, ExternalLink, Trash2 } from "lucide-vue-next";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminRepo from "@admin/entities/AdminRepo";
import { errorMessage } from "@admin/modules/errors";
import { joinParts, num } from "@admin/modules/format";
import { useUrlFilters } from "@admin/modules/useUrlFilters";
import BaseButton from "@shared/ui/BaseButton.vue";
import FieldSelect from "@shared/ui/FieldSelect.vue";
import type { IVitrina } from "@shared/types";

type AdminVitrina = IVitrina & {
   user?: { id: number; name: string; username: string | null };
   phone_clicks?: number;
   telegram_clicks?: number;
};
type Status = "pending" | "approved" | "rejected";

const STATUSES: { value: Status; label: string }[] = [
   { value: "pending", label: "Kutmoqda" },
   { value: "approved", label: "Ilovada" },
   { value: "rejected", label: "Rad etilgan" },
];
const STATUS_TONES: Record<Status, string> = { pending: "is-warning", approved: "", rejected: "is-danger" };
const TYPE_OPTIONS = [
   { value: "", label: "Barcha turlar" },
   { value: "shop", label: "Do'kon" },
   { value: "menu", label: "Menyu" },
   { value: "portfolio", label: "Portfolio" },
   { value: "pricelist", label: "Xizmatlar" },
   { value: "realty", label: "Ko'chmas mulk" },
];

const { filters, set } = useUrlFilters(
   { status: "", type: "" },
   {
      status: (value) => STATUSES.some((option) => option.value === value),
      type: (value) => TYPE_OPTIONS.some((option) => option.value === value),
   },
);

const items = ref<AdminVitrina[]>([]);
const loading = ref(true);
const error = ref("");
const notice = ref("");
const busyId = ref<number | null>(null);
const openId = ref<number | null>(null);
const confirm = ref<ConfirmState | null>(null);

const visible = computed(() =>
   items.value.filter(
      (item) => (!filters.value.status || item.status === filters.value.status) && (!filters.value.type || item.type === filters.value.type),
   ),
);
const openItem = computed(() => items.value.find((item) => item.id === openId.value) ?? null);
// Son faqat ish kutayotganlarga yoziladi
const statusTabs = computed(() => [
   { value: "", label: "Hammasi" },
   ...STATUSES.map((option) => ({
      ...option,
      count: option.value === "pending" ? items.value.filter((item) => item.status === "pending").length : undefined,
   })),
]);

const statusLabel = (value?: string) => STATUSES.find((option) => option.value === value)?.label ?? value ?? "";
const typeLabel = (value?: string) => TYPE_OPTIONS.find((option) => option.value === value)?.label ?? value ?? "";

async function load() {
   loading.value = true;
   error.value = "";
   try {
      const { data } = await AdminRepo.vitrinas();
      items.value = data;
   } catch (exception) {
      console.error("Vitrinalar yuklanmadi.", exception);
      error.value = "Ro'yxatni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
}

async function act(item: AdminVitrina, action: () => Promise<unknown>, success: string, failure: string) {
   busyId.value = item.id;
   error.value = "";
   notice.value = "";
   try {
      await action();
      notice.value = success;
   } catch (exception) {
      console.error(failure, exception);
      error.value = errorMessage(exception, failure);
   } finally {
      busyId.value = null;
   }
}

function update(item: AdminVitrina, payload: { status?: Status; is_verified?: boolean; reject_reason?: string }) {
   return act(
      item,
      async () => {
         const { data } = await AdminRepo.updateVitrina(item.id, payload);
         // Filtrga mos kelmasa ham oyna ochiq turadi — yangi holat ko'rinadi
         items.value = items.value.map((row) => (row.id === item.id ? { ...row, ...data } : row));
      },
      payload.status === "approved" ? "Tasdiqlandi, ilovada ko'rinadi." : "Saqlandi.",
      "Saqlab bo'lmadi.",
   );
}

function askReject(item: AdminVitrina) {
   confirm.value = {
      title: item.status === "approved" ? "Ilovadan olib tashlash" : "Rad etish",
      description: item.name,
      note: "Egasi sababni ilovada ko'radi va tuzatib, qayta yuborishi mumkin.",
      confirmText: item.status === "approved" ? "Olib tashlash" : "Rad etish",
      danger: true,
      input: "Masalan: rasmlar boshqa saytdan olingan",
      run: ({ text }) => update(item, { status: "rejected", reject_reason: text }),
   };
}

function askDelete(item: AdminVitrina) {
   confirm.value = {
      title: "Vitrinani o'chirish",
      description: item.name,
      note: "Mahsulotlari va rasmlari bilan butunlay o'chadi. Ortga qaytarib bo'lmaydi.",
      confirmText: "O'chirish",
      danger: true,
      run: () =>
         act(
            item,
            async () => {
               await AdminRepo.deleteVitrina(item.id);
               openId.value = null;
               items.value = items.value.filter((row) => row.id !== item.id);
            },
            "Vitrina o'chirildi.",
            "O'chirib bo'lmadi.",
         ),
   };
}

onMounted(load);
</script>
