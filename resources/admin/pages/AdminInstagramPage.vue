<template>
   <AdminPage :error="error" :retry="state ? undefined : load" :notice="notice">
      <AdminSkeleton v-if="!state && !error" />
      <template v-else-if="state">
         <p v-if="serverNote" class="adm-note">{{ serverNote }}</p>

         <section class="adm-section gap-5!">
            <BaseSwitch v-model="form.stories_enabled" :disabled="!state.available">
               <span class="block text-[15px] font-semibold">Storylar o'zi chiqsin</span>
               <span class="adm-note block">{{ scheduleNote }}</span>
            </BaseSwitch>
            <BaseSwitch v-model="form.bot_enabled" :disabled="!state.available">
               <span class="block text-[15px] font-semibold">Direktda bot javob bersin</span>
               <span class="adm-note block">Yozgan odamga e'lonlarni topib beradi.</span>
            </BaseSwitch>
         </section>

         <section class="adm-section">
            <header class="adm-section-head"><h2>Nechta va qachon</h2></header>
            <div class="grid grid-cols-2 gap-x-3 gap-y-4 sm:grid-cols-4">
               <label class="adm-field">
                  <span>Bir kunda</span>
                  <input v-model.number="form.daily_limit" type="number" inputmode="numeric" min="1" max="20" class="adm-input" />
               </label>
               <label class="adm-field">
                  <span>Orasi, daqiqa</span>
                  <input v-model.number="form.interval_minutes" type="number" inputmode="numeric" min="15" max="720" class="adm-input" />
               </label>
               <label class="adm-field">
                  <span>Soatdan</span>
                  <input v-model="form.window_start" type="time" class="adm-input" />
               </label>
               <label class="adm-field">
                  <span>Soatgacha</span>
                  <input v-model="form.window_end" type="time" class="adm-input" />
               </label>
            </div>
            <p v-if="capacity < form.daily_limit" class="adm-note">
               Bu oraliqda kuniga {{ capacity }} ta sig'adi. Ko'proq chiqishi uchun orasini qisqartiring yoki soatlarni kengaytiring.
            </p>
         </section>

         <section class="adm-section">
            <header class="adm-section-head"><h2>Oxirgi storylar</h2></header>
            <p v-if="!state.stories.length" class="adm-empty">Hali story yo'q.</p>
            <ul v-else class="adm-list">
               <li v-for="story in state.stories" :key="story.id" class="adm-row">
                  <a v-if="story.image" :href="story.image" target="_blank" rel="noopener" class="story-thumb" aria-label="Story rasmini ochish">
                     <img :src="story.image" alt="" loading="lazy" />
                  </a>
                  <span v-else class="story-thumb" />
                  <span class="adm-row-main">
                     <RouterLink
                        v-if="story.product"
                        class="adm-row-title"
                        :to="{ name: 'admin-products', query: { search: `#${story.product.id}`, open: story.product.id } }"
                     >
                        {{ story.product.title }}
                     </RouterLink>
                     <span v-else class="adm-row-title">E'lon o'chirilgan</span>
                     <span class="adm-row-meta is-wrap">
                        <span v-if="STATUS_NOTES[story.status]" class="adm-mark" :class="STATUS_NOTES[story.status]?.tone">
                           {{ STATUS_NOTES[story.status]?.text }},
                        </span>
                        {{ story.category }}<template v-if="story.error">. {{ story.error }}</template>
                     </span>
                  </span>
                  <span class="adm-row-end">{{ formatDateTime(story.created_at) }}</span>
               </li>
            </ul>
         </section>
      </template>

      <div v-if="dirty" class="adm-floatbar">
         <BaseButton severity="secondary" :disabled="saving" @click="form = { ...saved }">Bekor qilish</BaseButton>
         <BaseButton :loading="saving" @click="save">Saqlash</BaseButton>
      </div>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { RouterLink } from "vue-router";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import SystemRepo, { type InstagramForm, type InstagramState, type InstagramStory } from "@admin/entities/SystemRepo";
import { errorMessage } from "@admin/modules/errors";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseSwitch from "@shared/ui/BaseSwitch.vue";
import { formatDateTime } from "@shared/modules/formatters";

/** Chiqqan story — odatiy holat, unga belgi qo'yilmaydi */
const STATUS_NOTES: Partial<Record<InstagramStory["status"], { text: string; tone: string }>> = {
   failed: { text: "chiqmadi", tone: "is-danger" },
   pending: { text: "chiqarilyapti", tone: "" },
   generated: { text: "sinov", tone: "" },
};

const EMPTY: InstagramForm = {
   stories_enabled: false,
   bot_enabled: false,
   daily_limit: 8,
   window_start: "08:00",
   window_end: "22:00",
   interval_minutes: 90,
};

const state = ref<InstagramState | null>(null);
const form = ref<InstagramForm>({ ...EMPTY });
const saved = ref<InstagramForm>({ ...EMPTY });
const saving = ref(false);
const error = ref("");
const notice = ref("");

const dirty = computed(() => JSON.stringify(form.value) !== JSON.stringify(saved.value));

/** Serverdagi .env ga bog'liq holat: paneldan o'zgartirib bo'lmaydi, shuning uchun nima qilish kerakligi yoziladi */
const serverNote = computed(() => {
   if (!state.value) return "";
   if (!state.value.available) return "Instagram serverda o'chirilgan. Yoqish uchun .env faylida IG_ENABLED=true qiling.";
   if (state.value.dry_run) return "Sinov rejimi: rasm tayyorlanadi, lekin Instagramga chiqmaydi. Haqiqiy chiqarish uchun .env faylida IG_DRY_RUN=false qiling.";
   if (!state.value.configured) return "Instagram ulanmagan: serverdagi .env faylida IG_USER_ID va IG_ACCESS_TOKEN yo'q.";
   return "";
});

const scheduleNote = computed(() => {
   if (!state.value?.next_at) return "Hozir o'chirilgan.";
   return `Bugun ${state.value.today} ta ${state.value.dry_run ? "tayyorlandi" : "chiqdi"}. Keyingisi ${formatDateTime(state.value.next_at)}.`;
});

const minutes = (time: string) => {
   const [hour, minute] = time.split(":").map(Number);
   return hour * 60 + minute;
};
/** Tanlangan soatlarga nechta story sig'adi: orasi har safar tasodifiy ozgina uzayadi */
const capacity = computed(() => {
   const span = minutes(form.value.window_end) - minutes(form.value.window_start);
   const step = form.value.interval_minutes + (state.value?.jitter_minutes ?? 0);
   return span > 0 && step > 0 ? Math.ceil(span / step) : 0;
});

async function load() {
   error.value = "";
   try {
      const { data } = await SystemRepo.instagram();
      state.value = data;
      form.value = { ...data.settings };
      saved.value = { ...data.settings };
   } catch (exception) {
      console.error("Instagram holati yuklanmadi.", exception);
      error.value = "Ma'lumot yuklanmadi.";
   }
}

async function save() {
   saving.value = true;
   error.value = "";
   notice.value = "";
   try {
      const { data } = await SystemRepo.saveInstagram(form.value);
      await load();
      notice.value = data.message;
   } catch (exception) {
      error.value = errorMessage(exception, "Saqlab bo'lmadi.");
   } finally {
      saving.value = false;
   }
}

onMounted(load);
</script>

<style scoped>
/* Story 9:16 */
.story-thumb {
   width: 36px;
   height: 64px;
   flex: none;
   overflow: hidden;
   border-radius: 8px;
   background: var(--adm-soft);
}

.story-thumb img {
   width: 100%;
   height: 100%;
   object-fit: cover;
}
</style>
