<template>
   <AdminPage :error="error" :notice="notice">
      <label class="adm-field">
         <span>Har qatorda bitta so'z yoki ibora</span>
         <textarea v-model="words" rows="12" class="adm-input" placeholder="qurol&#10;nasha&#10;soxta diplom" :disabled="loading" />
         <small>
            E'londa shunday so'z bo'lsa, e'lon o'chmaydi: shikoyatlar ro'yxatiga tushadi va sizga xabar keladi. Kirill va lotin farqi yo'q,
            "qurol" yozilsa "qurollar" ham topiladi.
         </small>
      </label>
      <div class="adm-save">
         <BaseButton :loading="saving" :disabled="loading || !changed" @click="save">Saqlash</BaseButton>
         <span class="adm-note">{{ num(wordCount) }} ta so'z</span>
      </div>
      <RouterLink class="adm-link" :to="{ name: 'admin-products', query: { status: 'reported' } }">Shikoyat tushgan e'lonlar</RouterLink>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { RouterLink } from "vue-router";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminRepo from "@admin/entities/AdminRepo";
import { errorMessage } from "@admin/modules/errors";
import { num } from "@admin/modules/format";
import BaseButton from "@shared/ui/BaseButton.vue";

const words = ref("");
const savedWords = ref("");
const loading = ref(true);
const saving = ref(false);
const error = ref("");
const notice = ref("");

const changed = computed(() => words.value.trim() !== savedWords.value.trim());
const wordCount = computed(() => words.value.split("\n").filter((line) => line.trim().length >= 2).length);

async function save() {
   saving.value = true;
   error.value = "";
   notice.value = "";
   try {
      const { data } = await AdminRepo.updateModeration(words.value);
      savedWords.value = words.value;
      notice.value = data.message;
   } catch (exception) {
      error.value = errorMessage(exception, "Saqlab bo'lmadi.");
   } finally {
      saving.value = false;
   }
}

onMounted(async () => {
   try {
      const { data } = await AdminRepo.moderation();
      words.value = savedWords.value = data.banned_words ?? "";
   } catch (exception) {
      console.error("Taqiqlangan so'zlar yuklanmadi.", exception);
      error.value = "Ro'yxatni yuklab bo'lmadi.";
   } finally {
      loading.value = false;
   }
});
</script>
