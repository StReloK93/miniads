<template>
   <AdminPage :notice="notice">
      <AdminTabs :model-value="filters.tab" :tabs="TABS" @update:model-value="(tab) => set({ tab })" />

      <!-- Buferda mos narsa bor: avval ko'rsatiladi, o'zi qo'shilib ketmaydi -->
      <section v-if="clip" class="adm-clip">
         <p>{{ clip.text }}</p>
         <div>
            <BaseButton size="sm" severity="secondary" @click="dismissClip">Kerak emas</BaseButton>
            <BaseButton size="sm" @click="acceptClip">Qo'shish</BaseButton>
         </div>
      </section>

      <!-- HAVOLA: tanlangan postlar — filtrsiz, albatta joylanadi -->
      <template v-if="isLink">
         <section class="adm-section">
            <div class="adm-field">
               <label for="import-link">Telegram kanaldagi post havolasi</label>
               <div class="flex gap-2">
                  <input
                     id="import-link"
                     v-model="linkDraft"
                     type="url"
                     inputmode="url"
                     enterkeyhint="done"
                     class="adm-input"
                     placeholder="t.me/kanal/123"
                     :disabled="importing"
                     @paste="onLinkPaste"
                     @keydown.enter.prevent="commitLinkDraft"
                     @blur="commitLinkDraft"
                  />
                  <button type="button" class="adm-filter-btn" :disabled="importing" @click="pasteLinks">
                     <ClipboardPaste class="size-4" aria-hidden="true" />Qo'yish
                  </button>
               </div>
               <small v-if="linkError" class="text-(--adm-danger)!">{{ linkError }}</small>
               <small v-else>Sarlavha, narx, kategoriya, hudud va rasmlarni AI o'zi oladi. Faqat ochiq kanallardan.</small>
            </div>

            <ul v-if="links.length" class="adm-list">
               <li v-for="link in links" :key="link.url" class="adm-row">
                  <span class="adm-row-main">
                     <a class="adm-row-title" :href="link.url" target="_blank" rel="noopener">@{{ link.channel }}</a>
                     <span class="adm-row-meta">{{ link.post }}-post</span>
                  </span>
                  <button type="button" class="adm-icon-btn" aria-label="Olib tashlash" :disabled="importing" @click="removeLink(link)">
                     <X class="size-4.5" />
                  </button>
               </li>
            </ul>
         </section>
      </template>

      <!-- MATN: nusxalangan e'lon matni va rasmlari -->
      <template v-else>
         <section
            v-for="(draft, index) in drafts"
            :key="draft.id"
            class="adm-section"
            @paste="onPaste(draft, $event)"
            @dragover.prevent
            @drop.prevent="addImages(draft, $event.dataTransfer?.files)"
         >
            <header class="adm-section-head items-center!">
               <h2>{{ drafts.length > 1 ? `${index + 1}-e'lon` : "E'lon matni" }}</h2>
               <span class="flex gap-4">
                  <button type="button" class="adm-link" :disabled="importing" @click="pasteInto(draft)">Buferdan qo'yish</button>
                  <button v-if="drafts.length > 1" type="button" class="adm-link" :disabled="importing" @click="removeDraft(draft)">Olib tashlash</button>
               </span>
            </header>
            <textarea
               v-model="draft.text"
               rows="6"
               class="adm-input"
               :aria-label="`${index + 1}-e'lon matni`"
               placeholder="E'lon matnini shu yerga qo'ying. Rasmni ham qo'yish mumkin."
               :disabled="importing"
               @input="draft.error = ''"
            />
            <p v-if="draft.error || needsContact(draft)" class="adm-note text-(--adm-danger)!">
               {{ draft.error || "Matnda telefon raqami yoki @username bo'lishi kerak: xaridor shu orqali bog'lanadi." }}
            </p>

            <div class="adm-thumbs">
               <span v-for="(image, imageIndex) in draft.images" :key="image.url">
                  <img :src="image.url" alt="" />
                  <button type="button" aria-label="Rasmni olib tashlash" :disabled="importing" @click="removeImage(draft, imageIndex)">
                     <X class="size-3.5" />
                  </button>
               </span>
               <label v-if="draft.images.length < MAX_IMAGES">
                  <ImagePlus class="size-5" aria-hidden="true" />Rasm
                  <input type="file" accept="image/*" multiple class="sr-only" :disabled="importing" @change="onPick(draft, $event)" />
               </label>
            </div>

            <div class="flex items-end gap-2">
               <div class="adm-field w-60">
                  <span>Qancha turadi</span>
                  <FieldSelect v-model="draft.duration" :disabled="importing" :options="DURATIONS" />
               </div>
               <label v-if="draft.duration === 'days'" class="adm-field w-24">
                  <span>Kun</span>
                  <input v-model.number="draft.days" type="number" min="1" max="3650" class="adm-input" :disabled="importing" />
               </label>
            </div>
         </section>
         <button type="button" class="adm-link" :disabled="importing" @click="drafts.push(newDraft())">Yana bitta e'lon qo'shish</button>
      </template>

      <section class="adm-section gap-4!">
         <BaseSwitch v-model="publish" :disabled="importing"><span class="text-sm font-medium">Kanalga ham chiqarish</span></BaseSwitch>
         <!-- mousedown.prevent: maydon fokusini yo'qotib, ro'yxat tugmani surib yuborsa, bosish bekor bo'lib qolardi -->
         <BaseButton
            class="sm:justify-self-start"
            :loading="importing"
            :disabled="!ready"
            @mousedown.prevent
            @click="isLink ? importLinks() : importDrafts()"
         >
            {{ importing ? `Joylanmoqda, ${progress.done}/${progress.total}` : ready > 1 ? `${ready} ta e'lonni joylash` : "Joylash" }}
         </BaseButton>
      </section>

      <section v-if="results.length" class="adm-section">
         <header class="adm-section-head"><h2>Natija</h2></header>
         <ul class="adm-list">
            <li v-for="(result, index) in results" :key="index">
               <component
                  :is="result.product ? 'button' : 'div'"
                  :type="result.product ? 'button' : undefined"
                  class="adm-row"
                  @click="result.product && (editId = result.product.id)"
               >
                  <span class="adm-row-main">
                     <span class="adm-row-title">{{ result.product?.title ?? result.source }}</span>
                     <span class="adm-row-meta is-wrap">{{ resultDetail(result) }}</span>
                  </span>
                  <span class="adm-mark" :class="RESULT_MARKS[result.status]?.tone ?? 'is-danger'">
                     {{ RESULT_MARKS[result.status]?.label ?? "Qo'shilmadi" }}
                  </span>
               </component>
            </li>
         </ul>
      </section>

      <AdminProductEditDrawer :product-id="editId" @close="editId = null" @saved="(text) => (notice = text)" />
   </AdminPage>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { ClipboardPaste, ImagePlus, X } from "lucide-vue-next";
import AdminPage from "@admin/components/AdminPage.vue";
import AdminProductEditDrawer from "@admin/components/AdminProductEditDrawer.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import BotRepo, { type ImportResponse } from "@admin/entities/BotRepo";
import { canReadSilently, parsePostLinks, readClipboardImages, readClipboardText, type PostLink } from "@admin/modules/clipboard";
import { joinParts, num } from "@admin/modules/format";
import { shrinkImage } from "@admin/modules/images";
import { useUrlFilters } from "@admin/modules/useUrlFilters";
import BaseButton from "@shared/ui/BaseButton.vue";
import BaseSwitch from "@shared/ui/BaseSwitch.vue";
import FieldSelect from "@shared/ui/FieldSelect.vue";

const TABS = [
   { value: "link", label: "Havoladan" },
   { value: "text", label: "Matndan" },
];
const { filters, set } = useUrlFilters({ tab: "link" }, { tab: (value) => TABS.some((tab) => tab.value === value) });
const isLink = computed(() => filters.value.tab === "link");

const publish = ref(true);
const notice = ref("");
// Qo'shilgan e'lonni shu yerning o'zida tahrirlash
const editId = ref<number | null>(null);

/* ---------- Joylash: bittadan ketma-ket (har biri AI va rasmlarni kutadi) ---------- */

type Result = ImportResponse & { source: string };
const RESULT_MARKS: Record<string, { label: string; tone: string }> = {
   imported: { label: "Qo'shildi", tone: "is-success" },
   exists: { label: "Avval qo'shilgan", tone: "" },
};
const results = ref<Result[]>([]);
const importing = ref(false);
const progress = ref({ done: 0, total: 0 });
// Maydonda turgan, hali ro'yxatga tushmagan havola ham hisobda: tugma yozilishi bilan yonadi
const newLinks = computed(() => parsePostLinks(linkDraft.value).filter((link) => !hasLink(link)));
const ready = computed(() => (isLink.value ? links.value.length + newLinks.value.length : readyDrafts.value.length));

/** Navbatni bajaradi; joylanmaganlari sababi bilan `onFail`ga qaytadi */
async function runQueue<T>(queue: T[], source: (item: T) => string, send: (item: T) => Promise<{ data: ImportResponse }>, onFail: (item: T, message: string) => void) {
   importing.value = true;
   progress.value = { done: 0, total: queue.length };
   for (const item of queue) {
      try {
         const { data } = await send(item);
         results.value.unshift({ source: source(item), ...data });
      } catch (exception) {
         const data = (exception as { response?: { data?: Partial<ImportResponse> } }).response?.data;
         const message = data?.message || "Joylab bo'lmadi.";
         results.value.unshift({ source: source(item), status: data?.status ?? "error", message });
         onFail(item, message);
      }
      progress.value.done++;
   }
   importing.value = false;
}

function resultDetail(result: Result) {
   const product = result.product;
   if (!product) return result.message;
   const facts = joinParts(product.category, product.district, product.price && num(product.price), `${product.images.length} ta rasm`);
   return result.parsed_by === "rules" ? `${facts}. AI ishlamadi, qoidalar bo'yicha ajratildi: tekshirib chiqing.` : facts;
}

/* ---------- Havoladan ---------- */

const links = ref<PostLink[]>([]);
const linkDraft = ref("");
const linkError = ref("");

const hasLink = (link: PostLink) => links.value.some((item) => item.url.toLowerCase() === link.url.toLowerCase());
const removeLink = (link: PostLink) => (links.value = links.value.filter((item) => item.url !== link.url));

function addLinks(found: PostLink[]) {
   for (const link of found) if (!hasLink(link)) links.value.push(link);
   linkError.value = "";
}

/** Ctrl+V: havola(lar) bo'lsa — darhol ro'yxatga tushadi */
function onLinkPaste(event: ClipboardEvent) {
   const found = parsePostLinks(event.clipboardData?.getData("text/plain") ?? "");
   if (!found.length) return;
   event.preventDefault();
   addLinks(found);
}

function commitLinkDraft() {
   const text = linkDraft.value.trim();
   linkError.value = "";
   if (!text) return;
   const found = parsePostLinks(text);
   if (found.length) {
      addLinks(found);
      linkDraft.value = "";
   } else {
      linkError.value = "Bu post havolasi emas. Namuna: https://t.me/kanal/1234";
   }
}

async function pasteLinks() {
   const text = await readClipboardText();
   const found = parsePostLinks(text ?? "");
   dismissClip();
   if (found.length) addLinks(found);
   else if (text === null) linkError.value = "Brauzer buferni bermadi. Maydonni bosib turib «Qo'yish» qiling yoki Ctrl+V.";
   else linkError.value = "Buferda post havolasi yo'q.";
}

async function importLinks() {
   commitLinkDraft();
   const failed: PostLink[] = [];
   await runQueue(
      [...links.value],
      (link) => link.url,
      (link) => BotRepo.importUrl(link.url, publish.value),
      (link) => failed.push(link),
   );
   links.value = failed;
}

/* ---------- Matndan ---------- */

const MAX_IMAGES = 10;
const MIN_TEXT = 10;
const DURATIONS = [
   { label: "Kategoriya muddatigacha", value: "category" },
   { label: "Necha kun, o'zim yozaman", value: "days" },
   { label: "Muddatsiz", value: "permanent" },
];
type Draft = {
   id: number;
   text: string;
   images: { file: File; url: string }[];
   duration: "category" | "days" | "permanent";
   days: number;
   error: string;
};

let draftSeq = 0;
const newDraft = (): Draft => ({ id: ++draftSeq, text: "", images: [], duration: "category", days: 30, error: "" });
const drafts = ref<Draft[]>([newDraft()]);

// Telefon (93 123 45 67, +998931234567, 93-123-45-67) yoki @username — server ham shuni talab qiladi
const PHONE_RE = /(?<!\d)(?:\+?998[\s.-]*)?\(?[2-9]\d\)?[\s.-]?\d{3}[\s.-]?\d{2}[\s.-]?\d{2}(?!\d)/;
const USERNAME_RE = /@[A-Za-z][A-Za-z0-9_]{3,}/;
const hasText = (draft: Draft) => draft.text.trim().length >= MIN_TEXT;
const hasContact = (draft: Draft) => PHONE_RE.test(draft.text) || USERNAME_RE.test(draft.text);
const needsContact = (draft: Draft) => hasText(draft) && !hasContact(draft);
const readyDrafts = computed(() => drafts.value.filter((draft) => hasText(draft) && hasContact(draft)));

function removeDraft(draft: Draft) {
   draft.images.forEach((image) => URL.revokeObjectURL(image.url));
   drafts.value = drafts.value.filter((item) => item.id !== draft.id);
}

function removeImage(draft: Draft, index: number) {
   URL.revokeObjectURL(draft.images[index].url);
   draft.images.splice(index, 1);
}

async function addImages(draft: Draft, files?: FileList | File[] | null) {
   const images = [...(files ?? [])].filter((file) => file.type.startsWith("image/"));
   for (const file of images.slice(0, MAX_IMAGES - draft.images.length)) {
      const small = await shrinkImage(file);
      if (draft.images.length < MAX_IMAGES) draft.images.push({ file: small, url: URL.createObjectURL(small) });
   }
}

function onPick(draft: Draft, event: Event) {
   const input = event.target as HTMLInputElement;
   addImages(draft, input.files);
   input.value = "";
}

/** Ctrl+V: rasm bo'lsa — rasmlarga, matn esa odatdagidek maydonga tushadi */
function onPaste(draft: Draft, event: ClipboardEvent) {
   const files = [...(event.clipboardData?.files ?? [])].filter((file) => file.type.startsWith("image/"));
   if (!files.length) return;
   if (!event.clipboardData?.getData("text/plain")) event.preventDefault();
   addImages(draft, files);
}

async function pasteInto(draft: Draft) {
   const [text, images] = await Promise.all([readClipboardText(), readClipboardImages()]);
   dismissClip();
   draft.error = "";
   if (text?.trim()) draft.text = text.trim();
   if (images.length) await addImages(draft, images);
   if (text === null && !images.length) draft.error = "Brauzer buferni bermadi. Maydonni bosib turib «Qo'yish» qiling yoki Ctrl+V.";
   else if (!text?.trim() && !images.length) draft.error = "Bufer bo'sh.";
}

async function importDrafts() {
   const failed = new Set<number>();
   const queue = readyDrafts.value;
   await runQueue(
      queue,
      (draft) => draft.text.trim().split("\n")[0].slice(0, 80),
      (draft) =>
         BotRepo.importText({
            text: draft.text,
            publish: publish.value,
            duration: draft.duration,
            days: draft.days,
            images: draft.images.map((image) => image.file),
         }),
      (draft, message) => {
         // Server rad etgan sabab shu e'lon ostida qoladi
         draft.error = message;
         failed.add(draft.id);
      },
   );
   queue.filter((draft) => !failed.has(draft.id)).forEach(removeDraft);
   if (!drafts.value.length) drafts.value.push(newDraft());
}

/* ---------- Bufer: ruxsat avval berilgan bo'lsa (Chrome), sahifaga qaytganda jim tekshiriladi ---------- */

const clip = ref<{ text: string; accept: () => void } | null>(null);
let lastClip = "";

function dismissClip() {
   clip.value = null;
}

function acceptClip() {
   clip.value?.accept();
   dismissClip();
}

function offerClip(raw: string) {
   const text = raw.trim();
   if (isLink.value) {
      const fresh = parsePostLinks(text).filter((link) => !hasLink(link));
      if (!fresh.length) return;
      clip.value = {
         text: `Buferda: ${fresh.map((link) => `@${link.channel}, ${link.post}-post`).join("; ")}`,
         accept: () => addLinks(fresh),
      };
   } else if (text.length >= MIN_TEXT && !drafts.value.some((draft) => draft.text.trim() === text)) {
      clip.value = {
         text,
         accept: () => {
            if (!drafts.value.some((draft) => !draft.text.trim())) drafts.value.push(newDraft());
            const target = drafts.value.find((draft) => !draft.text.trim())!;
            target.text = text;
            target.error = "";
         },
      };
   }
}

async function checkClipboard() {
   if (document.visibilityState !== "visible" || importing.value || !(await canReadSilently())) return;
   const text = await readClipboardText();
   // Bir marta "Kerak emas" deyilgani qayta taklif qilinmaydi
   if (text === null || text === lastClip) return;
   lastClip = text;
   offerClip(text);
}

watch(isLink, () => {
   dismissClip();
   lastClip = "";
   checkClipboard();
});
onMounted(() => {
   window.addEventListener("focus", checkClipboard);
   document.addEventListener("visibilitychange", checkClipboard);
   checkClipboard();
});
onBeforeUnmount(() => {
   window.removeEventListener("focus", checkClipboard);
   document.removeEventListener("visibilitychange", checkClipboard);
});
</script>
