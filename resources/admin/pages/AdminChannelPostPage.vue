<template>
   <AdminPage :error="error" :notice="success">
      <form ref="formElement" class="post-grid" @submit.prevent="submit">
         <div class="adm-page">
            <!-- Qayerga: ikkalasini ham tanlash mumkin -->
            <fieldset class="adm-options">
               <legend>Qayerga</legend>
               <button
                  v-for="option in targetOptions"
                  :key="option.value"
                  type="button"
                  class="adm-option"
                  :class="{ 'is-active': targets.includes(option.value) }"
                  :aria-pressed="targets.includes(option.value)"
                  @click="toggleTarget(option.value)"
               >
                  {{ option.label }}<span v-if="option.count !== null">{{ num(option.count) }}</span>
               </button>
               <p v-if="targets.includes('bot')" class="adm-note w-full">
                  Har biriga shaxsan boradi. Ko'p yuborilsa, odamlar botni to'xtatib qo'yadi.
               </p>
            </fieldset>
            <AdminOptions v-if="targets.includes('bot') && audiences.length" v-model="audience" label="Botda kimlarga" :options="audiences" />

            <div class="adm-field">
               <div class="flex items-baseline justify-between">
                  <label for="post-text" class="font-medium">Matn</label>
                  <small :class="{ 'text-(--adm-danger)!': textTooLong }">{{ num(visibleLength) }} / {{ num(textLimit) }}</small>
               </div>
               <!-- Belgilangan matnni o'raydi (yoki kursor joyiga qo'yadi) -->
               <div class="post-editor">
                  <div class="post-tools" role="toolbar" aria-label="Matn ko'rinishi">
                     <button
                        v-for="tool in tools"
                        :key="tool.label"
                        type="button"
                        :title="`${tool.label}: ${tool.hint}`"
                        :aria-label="tool.label"
                        @mousedown.prevent
                        @click="applyTool(tool)"
                     >
                        <component :is="tool.icon" class="size-4" />
                     </button>
                  </div>
                  <textarea id="post-text" ref="textArea" v-model="text" rows="8" placeholder="Post matni" />
               </div>
               <small v-if="textTooLong" class="text-(--adm-danger)!">
                  {{ photo ? "Rasmli postda matn 1024 belgidan oshmasligi kerak." : "Matn 4096 belgidan oshmasligi kerak." }}
               </small>
            </div>

            <div class="adm-section">
               <div v-if="photoPreview" class="adm-row">
                  <img :src="photoPreview" alt="" class="size-14 rounded-lg object-cover" />
                  <span class="adm-row-main"><span class="adm-row-title">{{ photo?.name }}</span></span>
                  <button type="button" class="adm-link" @click="removePhoto">Olib tashlash</button>
               </div>
               <button v-else type="button" class="adm-filter-btn justify-self-start" @click="fileInput?.click()">
                  <ImagePlus class="size-4" aria-hidden="true" />Rasm qo'shish
               </button>
               <input ref="fileInput" type="file" accept="image/jpeg,image/png,image/webp" class="hidden" @change="onPhoto" />
            </div>

            <div class="adm-section gap-4!">
               <BaseSwitch v-model="withButton">
                  <span class="block text-sm font-medium">Ostida tugma</span>
                  <span class="adm-note block">Bosilsa ilova ochiladi</span>
               </BaseSwitch>
               <div v-if="withButton" class="grid gap-3 sm:grid-cols-2">
                  <label class="adm-field">
                     <span>Tugma yozuvi</span>
                     <input v-model="buttonText" maxlength="64" class="adm-input" placeholder="E'lon joylash" />
                  </label>
                  <label class="adm-field">
                     <span>Havola</span>
                     <input v-model="buttonUrl" type="url" inputmode="url" class="adm-input" placeholder="https://t.me/bot?startapp=create" />
                  </label>
                  <button
                     v-if="defaults && (buttonText !== defaults.button_text || buttonUrl !== defaults.button_url)"
                     type="button"
                     class="adm-link"
                     @click="resetButton"
                  >
                     Odatdagi tugmaga qaytarish
                  </button>
               </div>
            </div>

            <!-- Qachon: hozir yoki belgilangan vaqtda -->
            <div class="adm-section">
               <AdminOptions v-model="when" label="Qachon" :options="WHEN_OPTIONS" />
               <label v-if="when === 'later'" class="adm-field">
                  <span>Kun va soat</span>
                  <input v-model="publishAt" type="datetime-local" class="adm-input sm:max-w-64" :min="tashkentTime(new Date())" required />
                  <small>Toshkent vaqti bilan. Yuborilguncha bekor qilish mumkin.</small>
               </label>
            </div>
         </div>

         <!-- Oldindan ko'rish: serverdagi o'sha HTML — Telegram'da qanday ko'rinsa, shunday -->
         <aside class="adm-section">
            <header class="adm-section-head"><h2>Ko'rinishi</h2></header>
            <div class="post-preview">
               <div class="post-bubble">
                  <img v-if="photoPreview" :src="photoPreview" alt="" />
                  <!-- HTML serverda tayyorlanadi: matn ekranlangan, faqat Telegram teglari -->
                  <div v-if="previewHtml" class="tg-preview" v-html="previewHtml"></div>
                  <p v-else>Matn yozsangiz, shu yerda ko'rinadi.</p>
               </div>
               <span v-if="withButton && buttonText.trim()" class="post-button">{{ buttonText }}</span>
            </div>
         </aside>

         <!-- Hammaga ketishidan oldin o'zida ko'rish mumkin -->
         <div class="post-send">
            <p class="adm-note">{{ audienceText }}</p>
            <BaseButton severity="secondary" :disabled="!canTest" :loading="testing" @click="sendTest">O'zimga yuborib ko'rish</BaseButton>
            <BaseButton type="submit" :disabled="!canSend" :loading="sending">{{ when === "later" ? "Vaqtiga qo'yish" : "Yuborish" }}</BaseButton>
         </div>
      </form>

      <AdminPostHistory ref="history" :audiences="audiences" @restore="restore" @error="(message) => (error = message)" />

      <!-- Jonli post: kanal tepasida qadalgan, har 15 daqiqada tahrirlanadi (bildirishnomasiz) -->
      <section v-if="live" class="adm-section gap-4!">
         <BaseSwitch :model-value="live.enabled" :disabled="liveSaving" @update:model-value="toggleLive">
            <span class="block text-[15px] font-semibold">Kanal tepasida jonli post</span>
            <span class="adm-note block">
               Bo'limlarda nechta e'lon borligini ko'rsatadi va har 15 daqiqada yangilanadi. A'zolarga bildirishnoma bormaydi.
            </span>
         </BaseSwitch>
         <p v-if="!live.channels.length" class="adm-alert">Kanal sozlanmagan: serverdagi .env faylida TELEGRAM_CHANNELS bo'sh.</p>
         <AdminFold title="Ko'rinishi" :value="live.enabled && live.posted ? 'kanalda turibdi' : 'kanalda yo\'q'">
            <div class="post-preview">
               <!-- Matn serverda tayyorlanadi, nomlar ekranlangan; faqat <b>/<i> teglari -->
               <div class="post-bubble"><div class="tg-preview" v-html="live.preview"></div></div>
               <div class="grid grid-cols-2 gap-1">
                  <span v-for="button in live.buttons" :key="button" class="post-button">{{ button }}</span>
               </div>
            </div>
            <p class="adm-note">Qaysi bo'limlar chiqishi Sozlama, Kategoriyalar ichida belgilanadi ("Tezkor bo'limlarda chiqadi").</p>
         </AdminFold>
      </section>

      <AdminConfirm v-model="confirm" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch, type Component } from "vue";
import { Bold, Code, EyeOff, ImagePlus, Italic, Link, Quote, Strikethrough } from "lucide-vue-next";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import AdminFold from "@admin/components/AdminFold.vue";
import AdminOptions from "@admin/components/AdminOptions.vue";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminPostHistory from "@admin/components/AdminPostHistory.vue";
import PostRepo, { type LivePost, type PostDefaults, type PostTarget, type ScheduledPost } from "@admin/entities/PostRepo";
import { errorMessage } from "@admin/modules/errors";
import { num } from "@admin/modules/format";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseSwitch from "@shared/ui/BaseSwitch.vue";
import { formatDateTime } from "@shared/modules/formatters";

const STORAGE_KEY = "admin_channel_post_button";

const text = ref("");
const photo = ref<File | null>(null);
const photoPreview = ref<string | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);
const withButton = ref(true);
const buttonText = ref("");
const buttonUrl = ref("");
const defaults = ref<PostDefaults | null>(null);
const formElement = ref<HTMLFormElement | null>(null);
const history = ref<InstanceType<typeof AdminPostHistory> | null>(null);

/* ===== Qayerga ===== */
const EVERYONE = "all";
const targets = ref<PostTarget[]>(["channel"]);
const audience = ref(EVERYONE);
const audiences = computed(() => defaults.value?.audiences ?? []);
const audienceCount = (value: string) => audiences.value.find((item) => item.value === value)?.count ?? null;
const targetOptions = computed(() => [
   { value: "channel" as const, label: "Kanal", count: null },
   { value: "bot" as const, label: "Bot obunachilari", count: audienceCount(EVERYONE) },
]);

function toggleTarget(value: PostTarget) {
   targets.value = targets.value.includes(value) ? targets.value.filter((item) => item !== value) : [...targets.value, value];
}

const audienceText = computed(() => {
   const parts: string[] = [];
   if (targets.value.includes("channel")) {
      const count = defaults.value?.channels.length ?? 1;
      parts.push(count > 1 ? `${count} ta kanalga` : "kanalga");
   }
   if (targets.value.includes("bot")) parts.push(`bot orqali ${num(audienceCount(audience.value))} kishiga`);
   if (!parts.length) return "Qayerga yuborishni tanlang.";
   const time = when.value === "later" && publishAt.value ? `${formatDateTime(publishAt.value)} da ` : "";
   return `${parts.join(" va ")} ${time}yuboriladi.`.replace(/^./, (c) => c.toUpperCase());
});

/* ===== Qachon ===== */
const WHEN_OPTIONS = [
   { value: "now", label: "Hozir" },
   { value: "later", label: "Vaqtini belgilash" },
];
const when = ref("now");
const publishAt = ref("");

/** Vaqt maydoni qiymati: admin boshqa mamlakatda bo'lsa ham Toshkent vaqti ("2026-12-30T10:00") */
const tashkentTime = (date: Date) => date.toLocaleString("sv-SE", { timeZone: "Asia/Tashkent" }).slice(0, 16).replace(" ", "T");

// Bo'sh maydon o'rniga — keyingi butun soat
watch(when, (value) => {
   if (value !== "later" || publishAt.value) return;
   publishAt.value = `${tashkentTime(new Date(Date.now() + 3600_000)).slice(0, 14)}00`;
});

/* ===== Formatlash ===== */
type Tool = { label: string; hint: string; icon: Component; before: string; after: string; placeholder: string; line?: boolean };
const tools: Tool[] = [
   { label: "Qalin", hint: "**matn**", icon: Bold, before: "**", after: "**", placeholder: "qalin" },
   { label: "Qiya", hint: "__matn__", icon: Italic, before: "__", after: "__", placeholder: "qiya" },
   { label: "O'chirilgan", hint: "~~matn~~", icon: Strikethrough, before: "~~", after: "~~", placeholder: "eski narx" },
   { label: "Yashirin (spoiler)", hint: "||matn||", icon: EyeOff, before: "||", after: "||", placeholder: "yashirin" },
   { label: "Kod", hint: "`matn`", icon: Code, before: "`", after: "`", placeholder: "kod" },
   { label: "Havola", hint: "[matn](https://...)", icon: Link, before: "[", after: "](https://)", placeholder: "havola matni" },
   { label: "Iqtibos", hint: "> qator", icon: Quote, before: "> ", after: "", placeholder: "iqtibos", line: true },
];
const textArea = ref<HTMLTextAreaElement | null>(null);

/** Belgilangan matnni o'raydi; iqtibos — har bir qator boshiga "> ". Havolada kursor manzilga turadi */
async function applyTool(tool: Tool) {
   const area = textArea.value;
   if (!area) return;
   const { selectionStart: start, selectionEnd: end } = area;
   const selected = text.value.slice(start, end) || tool.placeholder;

   let inserted: string;
   if (tool.line) {
      const atLineStart = start === 0 || text.value[start - 1] === "\n";
      inserted = (atLineStart ? "" : "\n") + selected.split("\n").map((line) => `> ${line}`).join("\n");
   } else {
      inserted = tool.before + selected + tool.after;
   }
   text.value = text.value.slice(0, start) + inserted + text.value.slice(end);

   await nextTick();
   area.focus();
   if (tool.label === "Havola") {
      const urlStart = start + tool.before.length + selected.length + 2;
      area.setSelectionRange(urlStart, urlStart + "https://".length);
   } else if (tool.line) {
      area.setSelectionRange(start + inserted.length, start + inserted.length);
   } else {
      area.setSelectionRange(start + tool.before.length, start + tool.before.length + selected.length);
   }
}

/* ===== Oldindan ko'rish (serverdagi o'sha konvertor) ===== */
const previewHtml = ref("");
const visibleLength = ref(0);
let previewTimer: ReturnType<typeof setTimeout> | undefined;
let previewRequest = 0;

watch(text, (value) => {
   clearTimeout(previewTimer);
   if (!value.trim()) {
      previewHtml.value = "";
      visibleLength.value = 0;
      return;
   }
   previewTimer = setTimeout(async () => {
      const request = ++previewRequest;
      try {
         const { data } = await PostRepo.preview(value);
         // Eskirgan javob yangisini bosib ketmasin
         if (request !== previewRequest) return;
         previewHtml.value = data.html;
         visibleLength.value = data.length;
      } catch {
         // ko'rinish ixtiyoriy — yuborishda server baribir tekshiradi
      }
   }, 250);
});

const sending = ref(false);
const testing = ref(false);
const confirm = ref<ConfirmState | null>(null);
const error = ref("");
const success = ref("");

// Telegram cheklovi: rasm izohi 1024, oddiy xabar 4096 belgi
const textLimit = computed(() => (photo.value ? 1024 : 4096));
const textTooLong = computed(() => visibleLength.value > textLimit.value);
const canTest = computed(
   () =>
      text.value.trim().length > 0 &&
      !textTooLong.value &&
      (!withButton.value || Boolean(buttonText.value.trim() && buttonUrl.value.trim())),
);
const canSend = computed(() => canTest.value && targets.value.length > 0 && (when.value === "now" || Boolean(publishAt.value)));

function onPhoto(event: Event) {
   const file = (event.target as HTMLInputElement).files?.[0];
   if (!file) return;
   removePhoto();
   photo.value = file;
   photoPreview.value = URL.createObjectURL(file);
}

function removePhoto() {
   if (photoPreview.value) URL.revokeObjectURL(photoPreview.value);
   photo.value = null;
   photoPreview.value = null;
   if (fileInput.value) fileInput.value.value = "";
}

function resetButton() {
   if (!defaults.value) return;
   buttonText.value = defaults.value.button_text;
   buttonUrl.value = defaults.value.button_url;
}

function submit() {
   if (!canSend.value) return;
   error.value = "";
   success.value = "";
   // Belgilangan postni bekor qilish mumkin — tasdiq faqat darhol ketadigan uchun
   if (when.value === "later") {
      send();
      return;
   }
   confirm.value = {
      title: "Yuborilsinmi?",
      description: audienceText.value,
      note: "Yuborilgandan keyin uni bu yerdan o'chirib bo'lmaydi.",
      confirmText: "Yuborish",
      run: send,
   };
}

function payload(test = false) {
   return {
      text: text.value,
      photo: photo.value,
      button_text: withButton.value ? buttonText.value.trim() : null,
      button_url: withButton.value ? buttonUrl.value.trim() : null,
      targets: targets.value,
      audience: audience.value,
      publish_at: !test && when.value === "later" ? publishAt.value : null,
      test,
   };
}

/** Maydon xatosi bo'lsa — aynan o'shanisi */
function showError(exception: unknown) {
   const errors = (exception as { response?: { data?: { errors?: Record<string, string[]> } } }).response?.data?.errors;
   error.value = errors ? Object.values(errors).flat()[0] : errorMessage(exception, "Yuborib bo'lmadi.");
}

async function send() {
   sending.value = true;
   try {
      const { data } = await PostRepo.send(payload());
      success.value = data.message;
      text.value = "";
      removePhoto();
      when.value = "now";
      publishAt.value = "";
      history.value?.load();
   } catch (exception) {
      showError(exception);
   } finally {
      sending.value = false;
   }
}

/** Faqat adminning o'ziga — matn va rasm saqlanib qoladi */
async function sendTest() {
   if (!canTest.value) return;
   error.value = "";
   success.value = "";
   testing.value = true;
   try {
      const { data } = await PostRepo.send(payload(true));
      success.value = data.message;
   } catch (exception) {
      showError(exception);
   } finally {
      testing.value = false;
   }
}

/** Bekor qilingan post formaga qaytadi (yozib turgan matni bo'lsa — unga tegilmaydi) */
function restore(post: ScheduledPost) {
   if (text.value.trim()) {
      success.value = "Post bekor qilindi.";
      return;
   }
   text.value = post.text;
   targets.value = post.targets;
   audience.value = post.audience;
   withButton.value = Boolean(post.button_text);
   if (post.button_text && post.button_url) {
      buttonText.value = post.button_text;
      buttonUrl.value = post.button_url;
   }
   if (new Date(post.publish_at) > new Date()) {
      publishAt.value = tashkentTime(new Date(post.publish_at));
      when.value = "later";
   }
   success.value = "Post bekor qilindi, matni formaga qaytdi.";
   formElement.value?.scrollIntoView({ block: "start", behavior: "smooth" });
}

onBeforeUnmount(() => {
   clearTimeout(previewTimer);
});

/* ===== Jonli post ===== */
const live = ref<LivePost | null>(null);
const liveSaving = ref(false);

async function loadLive() {
   const { data } = await PostRepo.live();
   live.value = data;
}

async function toggleLive(enabled: boolean) {
   if (!live.value) return;
   error.value = "";
   success.value = "";
   liveSaving.value = true;
   try {
      const { data } = await PostRepo.updateLive(enabled);
      success.value = data.message;
   } catch (exception) {
      error.value = errorMessage(exception, "Saqlab bo'lmadi.");
   } finally {
      liveSaving.value = false;
      // Kalit holati serverdagi haqiqiy holatga qaytadi (xato bo'lsa ham)
      await loadLive().catch(() => {});
   }
}

// Oxirgi ishlatilgan tugma eslab qolinadi
watch([buttonText, buttonUrl], ([label, url]) => {
   try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify({ label, url }));
   } catch {
      // ignore
   }
});

onMounted(async () => {
   loadLive().catch((err) => console.error("Live post state failed.", err));
   const { data } = await PostRepo.defaults();
   defaults.value = data;

   let saved: { label?: string; url?: string } = {};
   try {
      saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || "{}");
   } catch {
      // ignore
   }
   buttonText.value = saved.label || data.button_text;
   buttonUrl.value = saved.url || data.button_url;
});
</script>

<style scoped>
.post-grid {
   display: grid;
   grid-template-columns: minmax(0, 1fr);
   gap: 24px;
}

/* Vositalar matn maydoni bilan bitta blok */
.post-editor {
   border: 1px solid var(--z-border);
   border-radius: 12px;
}

.post-editor:focus-within {
   border-color: var(--z-foreground);
}

.post-tools {
   display: grid;
   grid-template-columns: repeat(7, minmax(0, 1fr));
   border-bottom: 1px solid var(--adm-line);
}

.post-tools button {
   display: grid;
   height: 40px;
   place-items: center;
   border: 0;
   border-radius: 12px;
   background: none;
   color: var(--z-muted-text);
}

.post-tools button:hover {
   color: var(--z-foreground);
}

.post-editor textarea {
   display: block;
   width: 100%;
   border: 0;
   background: none;
   padding: 12px 14px;
   color: var(--z-foreground);
   font-size: 16px;
   line-height: 1.5;
   outline: none;
}

.post-editor textarea::placeholder {
   color: var(--z-muted-text);
   opacity: 1;
}

.post-preview {
   display: grid;
   grid-template-columns: minmax(0, 340px);
   gap: 4px;
   justify-content: center;
   border-radius: 14px;
   background: var(--adm-soft);
   padding: 16px;
}

.post-bubble {
   overflow: hidden;
   border-radius: 14px;
   background: var(--z-background);
   font-size: 14px;
   line-height: 1.5;
}

.post-bubble img {
   width: 100%;
   max-height: 288px;
   object-fit: cover;
}

.post-bubble p,
.tg-preview {
   margin: 0;
   overflow-wrap: anywhere;
   padding: 10px 14px;
   white-space: pre-wrap;
}

.post-bubble p {
   color: var(--z-muted-text);
}

.post-button {
   overflow: hidden;
   border-radius: 10px;
   background: var(--z-background);
   padding: 9px 12px;
   font-size: 13px;
   font-weight: 500;
   text-align: center;
   text-overflow: ellipsis;
   white-space: nowrap;
}

.post-send {
   display: grid;
   gap: 8px;
}

@media (min-width: 700px) {
   .post-send {
      grid-template-columns: 1fr auto auto;
      align-items: center;
   }
}

@media (min-width: 960px) {
   .post-grid {
      grid-template-columns: minmax(0, 1fr) 340px;
      gap: 24px 48px;
   }

   .post-send {
      grid-column: 1;
      justify-content: start;
   }

   .post-editor textarea {
      font-size: 14px;
   }

   .post-tools {
      display: flex;
      padding: 0 4px;
   }

   .post-tools button {
      width: 40px;
   }
}

/* Telegram teglari ko'rinishi */
.tg-preview :deep(a) {
   color: #2481cc;
   text-decoration: none;
}

.tg-preview :deep(code),
.tg-preview :deep(pre) {
   font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
   font-size: 0.8125rem;
}

.tg-preview :deep(pre) {
   margin: 0.25rem 0;
   border-radius: 0.375rem;
   background: var(--z-muted);
   padding: 0.375rem 0.5rem;
   white-space: pre-wrap;
}

.tg-preview :deep(tg-spoiler) {
   border-radius: 0.25rem;
   background: var(--z-muted-text);
   color: transparent;
   cursor: pointer;
   transition: color 0.2s ease, background-color 0.2s ease;
}

.tg-preview :deep(tg-spoiler:hover) {
   background: transparent;
   color: inherit;
}

.tg-preview :deep(blockquote) {
   display: block;
   margin: 0.25rem 0;
   border-left: 3px solid #2481cc;
   border-radius: 0.25rem;
   background: color-mix(in srgb, #2481cc 8%, transparent);
   padding: 0.25rem 0.5rem;
}
</style>
