<template>
   <AdminPage :subtitle="summary" :error="error" :retry="state ? undefined : load" :notice="notice">
      <AdminSkeleton v-if="!state && !error" />
      <template v-else-if="state">
         <ul class="adm-list">
            <!-- Izoh butun enida: telefonda nom bilan holat orasida siqilib qolmasin -->
            <li v-for="check in checks" :key="check.key" class="adm-row">
               <span class="adm-row-main">
                  <span class="flex items-baseline justify-between gap-3">
                     <span class="adm-row-title">{{ check.label }}</span>
                     <span class="adm-mark" :class="TONES[check.status]">{{ check.value }}</span>
                  </span>
                  <span v-if="check.note" class="adm-row-meta is-wrap">{{ check.note }}</span>
               </span>
            </li>
         </ul>

         <section v-if="state.failed_jobs.length" class="adm-section">
            <header class="adm-section-head"><h2>Bajarilmagan ishlar</h2></header>
            <ul class="adm-list">
               <li v-for="job in state.failed_jobs" :key="job.id" class="adm-row">
                  <span class="adm-row-main">
                     <span class="adm-row-title">{{ job.label }}</span>
                     <span class="adm-row-meta is-wrap">{{ job.error }}</span>
                  </span>
                  <span class="adm-row-end">{{ formatDateTime(job.failed_at) }}</span>
               </li>
            </ul>
            <p class="adm-note">Bir hafta ko'rinib turadi.</p>
         </section>

         <section class="adm-section">
            <header class="adm-section-head">
               <h2>Baza nusxasi</h2>
               <button type="button" class="adm-link" :disabled="waiting" @click="backup">{{ waiting ? "Olinyapti" : "Hozir olish" }}</button>
            </header>
            <ul v-if="state.backups.files.length" class="adm-list">
               <li v-for="file in state.backups.files" :key="file.name" class="adm-row">
                  <span class="adm-row-main"><span class="adm-row-title">{{ formatDateTime(file.created_at) }}</span></span>
                  <span class="adm-row-end">{{ fileSize(file.size) }}</span>
               </li>
            </ul>
            <p v-else class="adm-empty">Hali nusxa yo'q.</p>
            <p class="adm-note">
               Har kuni 03:00 da olinadi va {{ state.backups.keep_days }} kun saqlanadi. Serverdagi joyi:
               <span class="break-all">{{ state.backups.directory }}</span>. Ichida e'lonlar, odamlar va sozlamalar bor, rasmlar yo'q.
               Server diski buzilsa nusxa ham yo'qoladi, shuning uchun uni vaqti-vaqti bilan boshqa joyga ham ko'chirib turing.
            </p>
         </section>
      </template>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import SystemRepo, { type CheckStatus, type SystemState } from "@admin/entities/SystemRepo";
import { errorMessage } from "@admin/modules/errors";
import { fileSize } from "@admin/modules/format";
import { formatDateTime } from "@shared/modules/formatters";

const TONES: Record<CheckStatus, string> = { danger: "is-danger", warning: "is-warning", ok: "", off: "" };
const ORDER: CheckStatus[] = ["danger", "warning", "ok", "off"];

/** Nusxa fonda olinadi: tayyor bo'lguncha shuncha vaqtda bir so'raladi */
const POLL_MS = 10_000;
const POLL_LIMIT = 18;

const state = ref<SystemState | null>(null);
const error = ref("");
const notice = ref("");
const waiting = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

/** Muammolar tepada */
const checks = computed(() =>
   [...(state.value?.checks ?? [])].sort((a, b) => ORDER.indexOf(a.status) - ORDER.indexOf(b.status)),
);
const summary = computed(() => {
   if (!state.value) return undefined;
   const count = state.value.checks.filter((check) => check.status === "danger" || check.status === "warning").length;
   return count ? `${count} ta narsaga qarash kerak` : "Hammasi joyida";
});

async function load() {
   error.value = "";
   try {
      const { data } = await SystemRepo.state();
      state.value = data;
   } catch (exception) {
      console.error("Tizim holati yuklanmadi.", exception);
      error.value = "Ma'lumot yuklanmadi.";
   }
}

async function backup() {
   waiting.value = true;
   notice.value = "";
   error.value = "";
   try {
      const { data } = await SystemRepo.backup();
      notice.value = data.message;
      waitForBackup(state.value?.backups.files[0]?.name);
   } catch (exception) {
      error.value = errorMessage(exception, "Nusxa olib bo'lmadi.");
      waiting.value = false;
   }
}

function waitForBackup(previous: string | undefined, attempt = 1) {
   timer = setTimeout(async () => {
      await load();
      const latest = state.value?.backups.files[0]?.name;
      if (latest && latest !== previous) {
         notice.value = "Baza nusxasi tayyor.";
         waiting.value = false;
      } else if (attempt >= POLL_LIMIT) {
         error.value = "Nusxa hali tayyor bo'lmadi. Avtomatik ishlar ishlayotganini tekshiring.";
         waiting.value = false;
      } else {
         waitForBackup(previous, attempt + 1);
      }
   }, POLL_MS);
}

onMounted(load);
onBeforeUnmount(() => clearTimeout(timer));
</script>
