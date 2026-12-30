<template>
   <AdminPage :error="error" :retry="loaded ? undefined : load" :notice="notice">
      <form class="adm-section gap-4!" @submit.prevent="block">
         <div class="grid gap-4 sm:grid-cols-2">
            <label class="adm-field">
               <span>Raqam yoki @username</span>
               <input v-model="form.contact" class="adm-input" maxlength="64" placeholder="93-123-45-67" autocomplete="off" />
            </label>
            <label class="adm-field">
               <span>Sababi (ixtiyoriy)</span>
               <input v-model="form.reason" class="adm-input" maxlength="200" placeholder="Masalan: firibgar" autocomplete="off" />
            </label>
         </div>
         <label class="flex min-h-11 cursor-pointer items-center gap-3 text-sm select-none">
            <input v-model="form.archive_products" type="checkbox" class="size-4.5 accent-(--z-primary)" />
            Shu raqam bilan turgan e'lonlarni arxivlash
         </label>
         <div class="adm-save">
            <BaseButton type="submit" :loading="saving" :disabled="!form.contact.trim()">Taqiqlash</BaseButton>
         </div>
         <p class="adm-note">
            Bu raqam bilan ilovada e'lon ham, vitrina ham ochib bo'lmaydi. AI kanallardan ham olmaydi. Raqam qanday yozilgani farq qilmaydi.
         </p>
      </form>

      <section class="adm-section">
         <header v-if="contacts.length" class="adm-section-head"><h2>Taqiqlanganlar</h2><span>{{ num(contacts.length) }} ta</span></header>
         <AdminSkeleton v-if="!loaded && !error" />
         <p v-else-if="loaded && !contacts.length" class="adm-empty">Hozircha taqiqlangan raqam yo'q.</p>
         <ul v-else class="adm-list">
            <li v-for="item in contacts" :key="item.id" class="adm-row">
               <span class="adm-row-main">
                  <span class="adm-row-title">{{ item.contact }}</span>
                  <span class="adm-row-meta is-wrap">{{ joinParts(item.reason, item.author, formatDateTime(item.created_at)) }}</span>
               </span>
               <button type="button" class="adm-link" @click="askUnblock(item)">Olib tashlash</button>
            </li>
         </ul>
      </section>
      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { onMounted, ref } from "vue";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminRepo, { type BlockedContact } from "@admin/entities/AdminRepo";
import { errorMessage } from "@admin/modules/errors";
import { joinParts, num } from "@admin/modules/format";
import BaseButton from "@shared/ui/BaseButton.vue";
import { formatDateTime } from "@shared/modules/formatters";

const emptyForm = () => ({ contact: "", reason: "", archive_products: false });

const form = ref(emptyForm());
const contacts = ref<BlockedContact[]>([]);
const loaded = ref(false);
const saving = ref(false);
const error = ref("");
const notice = ref("");
const confirm = ref<ConfirmState | null>(null);

async function load() {
   error.value = "";
   try {
      const { data } = await AdminRepo.blockedContacts();
      contacts.value = data;
      loaded.value = true;
   } catch (exception) {
      console.error("Taqiqlangan raqamlar yuklanmadi.", exception);
      error.value = "Ro'yxatni yuklab bo'lmadi.";
   }
}

async function run(action: () => Promise<{ data: { message: string } }>, failure: string): Promise<boolean> {
   error.value = "";
   notice.value = "";
   try {
      const { data } = await action();
      await load();
      notice.value = data.message;
      return true;
   } catch (exception) {
      error.value = errorMessage(exception, failure);
      return false;
   }
}

async function block() {
   saving.value = true;
   if (await run(() => AdminRepo.blockContact(form.value), "Taqiqlab bo'lmadi.")) form.value = emptyForm();
   saving.value = false;
}

function askUnblock(item: BlockedContact) {
   confirm.value = {
      title: `${item.contact} taqiqdan chiqarilsinmi?`,
      note: "Bu raqam bilan yana e'lon qo'yish mumkin bo'ladi. Arxivlangan e'lonlar o'zi qaytmaydi.",
      confirmText: "Taqiqdan chiqarish",
      run: () => run(() => AdminRepo.unblockContact(item.id), "Taqiqdan chiqarib bo'lmadi."),
   };
}

onMounted(load);
</script>
