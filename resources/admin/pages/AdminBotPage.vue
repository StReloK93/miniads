<template>
   <AdminPage :error="error" :retry="load" :notice="notice">
      <AdminSkeleton v-if="!stats" />
      <template v-else>
         <section class="adm-section gap-4!">
            <BaseSwitch v-model="form.is_enabled">
               <span class="block text-[15px] font-semibold">Kanallardan o'zi olib kelsin</span>
               <span class="adm-note block">
                  Har soatda ishlaydi. Oxirgi marta: {{ stats.last_run_at ? timeAgo(stats.last_run_at) : "hali ishlamagan" }}.
               </span>
            </BaseSwitch>
            <BaseButton class="sm:justify-self-start" severity="secondary" :loading="running" @click="runNow">
               {{ running ? "Ishlayapti" : "Hozir bir marta ishga tushirish" }}
            </BaseButton>
         </section>

         <AdminStats
            :items="[
               { key: 'today', label: 'Bugun qo\'shildi', value: stats.today_imported_count, note: `chegara ${num(saved.daily_limit)}` },
               { key: 'total', label: 'Jami AI e\'lonlari', value: stats.total_bot_products, note: `odamlarniki ${num(stats.total_user_products)}` },
               { key: 'ai', label: 'AI so\'rovlari', value: stats.ai_usage.requests, note: `limitning ${percent(stats.ai_usage.tokens, stats.ai_usage.limit)}` },
            ]"
         />

         <!-- Sozlamalar yig'ilgan: hozirgi qiymati o'ngda ko'rinib turadi -->
         <div>
            <AdminFold title="Kanallar" :value="`${channelCount} ta`">
               <label class="adm-field">
                  <textarea v-model="form.channels" rows="8" class="adm-input" aria-label="Kanallar" placeholder="@navoiy_bozor&#10;@karmana_bozor" />
                  <small>Har qatorda bitta kanal. Faqat ochiq kanallar o'qiladi.</small>
               </label>
            </AdminFold>

            <AdminFold title="Nechta e'lon" :value="`soatiga ${form.hourly_limit}, kuniga ${form.daily_limit}`">
               <div class="grid grid-cols-2 gap-3">
                  <label class="adm-field">
                     <span>Bir soatda</span>
                     <input v-model.number="form.hourly_limit" type="number" min="1" max="50" class="adm-input" />
                  </label>
                  <label class="adm-field">
                     <span>Bir kunda</span>
                     <input v-model.number="form.daily_limit" type="number" min="1" max="1000" class="adm-input" />
                  </label>
               </div>
            </AdminFold>

            <AdminFold title="Kanalimga chiqarish" :value="form.telegram_post_enabled ? `${pad(form.telegram_start_hour)}:00–${pad(form.telegram_end_hour)}:59` : 'O\'chiq'">
               <BaseSwitch v-model="form.telegram_post_enabled"><span class="text-sm">Har soatda bittasi kanalga ham chiqsin</span></BaseSwitch>
               <div v-if="form.telegram_post_enabled" class="grid grid-cols-2 gap-3">
                  <label class="adm-field">
                     <span>Soatdan</span>
                     <input v-model.number="form.telegram_start_hour" type="number" min="0" max="23" class="adm-input" />
                  </label>
                  <label class="adm-field">
                     <span>Soatgacha</span>
                     <input v-model.number="form.telegram_end_hour" type="number" min="0" max="23" class="adm-input" />
                  </label>
               </div>
            </AdminFold>

            <AdminFold title="E'lonni kim tahlil qiladi" :value="providerLabel">
               <AdminOptions
                  label="Model"
                  :model-value="form.ai_provider"
                  :options="PROVIDERS"
                  @update:model-value="(value) => (form.ai_provider = value as BotProvider)"
               />
               <p v-if="form.ai_provider === 'regex'" class="adm-note">
                  Bepul, lekin aniqligi past: faqat aniq yozilgan postlar olinadi, kategoriya kalit so'zlardan topiladi.
               </p>
               <label v-else class="adm-field">
                  <span>API kalit</span>
                  <input v-model="form.ai_api_key" type="password" autocomplete="off" class="adm-input" placeholder="Bo'sh qolsa, serverdagi kalit ishlaydi" />
                  <small>{{ envKeyName }}: {{ envKeyExists ? "serverda bor" : "serverda yo'q" }}. Model: {{ modelName ?? "tanlanmagan" }}.</small>
               </label>
            </AdminFold>

            <AdminFold title="Bugun ko'rilgan postlar" :value="`${num(seenTotal)} ta`">
               <AdminRankList :rows="seenRows" empty="Bugun hali post ko'rilmagan." :limit="8" />
            </AdminFold>

            <AdminFold title="Qanday ishlaydi">
               <ul class="adm-note grid list-disc gap-1.5 pl-4">
                  <li>Har soatda kanallarning so'nggi postlari o'qiladi. 7 kundan eskisi va bir marta ko'rilgani olinmaydi.</li>
                  <li>Telefoni yoki @username'i yo'q postlar, reklama, yangilik va tabriklar tashlab yuboriladi.</li>
                  <li>AI e'lonmi yoki yo'qligini aniqlaydi, sarlavha, narx, kategoriya va hududni ajratadi.</li>
                  <li>Bir xil matn yoki bir xil telefonli o'xshash e'lon qayta qo'shilmaydi.</li>
                  <li>Rasmlar 4 tagacha olinadi; Ish va Ta'lim kabi rasmsiz bo'limlarga olinmaydi.</li>
                  <li>Taqiqlangan so'zlar bu e'lonlarga ham tegishli.</li>
               </ul>
            </AdminFold>
         </div>
      </template>

      <div v-if="dirty" class="adm-floatbar">
         <BaseButton severity="secondary" :disabled="saving" @click="form = { ...saved }">Bekor qilish</BaseButton>
         <BaseButton :loading="saving" @click="save">Saqlash</BaseButton>
      </div>
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import AdminFold from "@admin/components/AdminFold.vue";
import AdminOptions from "@admin/components/AdminOptions.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminRankList from "@admin/components/AdminRankList.vue";
import AdminSkeleton from "@admin/components/AdminSkeleton.vue";
import AdminStats from "@admin/components/AdminStats.vue";
import BotRepo, { type BotProvider, type BotSetting, type BotStats } from "@admin/entities/BotRepo";
import { errorMessage } from "@admin/modules/errors";
import { num, percent } from "@admin/modules/format";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseSwitch from "@shared/ui/BaseSwitch.vue";
import { timeAgo } from "@shared/modules/formatters";

const DEFAULTS: BotSetting = {
   is_enabled: false,
   hourly_limit: 7,
   daily_limit: 150,
   channels: "",
   telegram_post_enabled: true,
   telegram_start_hour: 8,
   telegram_end_hour: 23,
   ai_provider: "gemini",
   ai_api_key: "",
};
const PROVIDERS: { value: BotProvider; label: string }[] = [
   { value: "gemini", label: "Google Gemini" },
   { value: "openai", label: "OpenAI" },
   { value: "regex", label: "AI'siz" },
];
const SEEN_LABELS: Record<string, string> = {
   imported: "Qo'shildi",
   filtered: "Aloqasi yo'q yoki reklama",
   duplicate: "Takror",
   rejected: "AI: e'lon emas",
   old: "7 kundan eski",
};

const form = ref<BotSetting>({ ...DEFAULTS });
const saved = ref<BotSetting>({ ...DEFAULTS });
const stats = ref<BotStats | null>(null);
const saving = ref(false);
const running = ref(false);
const error = ref("");
const notice = ref("");

const dirty = computed(() => JSON.stringify(form.value) !== JSON.stringify(saved.value));
const channelCount = computed(() => form.value.channels.split("\n").filter((line) => line.trim()).length);
const aiKey = computed(() => (form.value.ai_provider === "openai" ? "openai" : "gemini"));
const modelName = computed(() => stats.value?.ai_models[aiKey.value]);
const envKeyName = computed(() => `${aiKey.value.toUpperCase()}_API_KEY`);
const envKeyExists = computed(() => stats.value?.ai_keys[aiKey.value]);
const providerLabel = computed(() => PROVIDERS.find((option) => option.value === form.value.ai_provider)?.label ?? "");
const pad = (hour: number) => String(hour ?? 0).padStart(2, "0");

const seen = computed(() => Object.entries(stats.value?.today_seen ?? {}).sort((a, b) => b[1] - a[1]));
const seenTotal = computed(() => seen.value.reduce((sum, [, count]) => sum + count, 0));
const seenRows = computed(() => seen.value.map(([status, count]) => ({ label: SEEN_LABELS[status] ?? status, value: count, detail: `${num(count)} ta` })));

async function load() {
   error.value = "";
   try {
      const { data } = await BotRepo.settings();
      if (data.setting) {
         const known = Object.keys(DEFAULTS).map((key) => [key, data.setting![key as keyof BotSetting] ?? DEFAULTS[key as keyof BotSetting]]);
         saved.value = { ...DEFAULTS, ...Object.fromEntries(known) };
         form.value = { ...saved.value };
      }
      if (data.stats) stats.value = data.stats;
   } catch (exception) {
      console.error("Bot sozlamalari yuklanmadi.", exception);
      error.value = errorMessage(exception, "Sozlamalarni yuklab bo'lmadi.");
   }
}

async function act(busy: typeof saving, action: () => Promise<{ data?: { message?: string } }>, success: string, failure: string) {
   busy.value = true;
   error.value = "";
   notice.value = "";
   try {
      const { data } = await action();
      await load();
      notice.value = data?.message || success;
   } catch (exception) {
      console.error(failure, exception);
      error.value = errorMessage(exception, failure);
   } finally {
      busy.value = false;
   }
}
const save = () => act(saving, () => BotRepo.saveSettings(form.value), "Saqlandi.", "Saqlab bo'lmadi.");
const runNow = () => act(running, () => BotRepo.runNow(), "Bajarildi.", "Ishga tushirib bo'lmadi.");

onMounted(load);
</script>
