<template>
   <section v-if="scheduled.length" class="adm-section">
      <header class="adm-section-head"><h2>Rejalashtirilgan</h2></header>
      <ul class="adm-list">
         <li v-for="post in scheduled" :key="post.id" class="adm-row">
            <span class="adm-row-main">
               <span class="adm-row-title">{{ post.text }}</span>
               <span class="adm-row-meta is-wrap">
                  <span v-if="post.status === 'failed'" class="adm-mark is-danger">Yuborilmadi: </span>
                  <template v-if="post.status === 'waiting'">{{ formatDateTime(post.publish_at) }} da {{ targetsLabel(post) }}</template>
                  <template v-else>{{ formatDateTime(post.publish_at) }}. {{ post.result ?? "Yuborilmoqda" }}</template>
               </span>
            </span>
            <button v-if="post.status === 'waiting' || post.status === 'failed'" type="button" class="adm-link" @click="askCancel(post)">
               {{ post.status === "waiting" ? "Bekor qilish" : "Qaytarish" }}
            </button>
         </li>
      </ul>
   </section>

   <!-- Bot obunachilariga yuborilganlar: nechtasiga yetdi -->
   <section v-if="broadcasts.length" class="adm-section">
      <header class="adm-section-head"><h2>Botga yuborilganlar</h2></header>
      <ul class="adm-list">
         <li v-for="item in broadcasts" :key="item.id" class="adm-row">
            <span class="adm-row-main">
               <span class="adm-row-title">{{ item.text }}</span>
               <span class="adm-row-meta">{{ joinParts(broadcastResult(item), item.audience?.toLowerCase()) }}</span>
            </span>
            <span class="adm-row-end">{{ timeAgo(item.created_at) }}</span>
         </li>
      </ul>
   </section>
   <AdminConfirm v-model="confirm" />
</template>

<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from "vue";
import AdminConfirm, { type ConfirmState } from "@admin/components/AdminConfirm.vue";
import PostRepo, { type BroadcastItem, type PostAudience, type ScheduledPost } from "@admin/entities/PostRepo";
import { errorMessage } from "@admin/modules/errors";
import { joinParts, num } from "@admin/modules/format";
import { formatDateTime, timeAgo } from "@shared/modules/formatters";

const props = defineProps<{ audiences: PostAudience[] }>();
const emit = defineEmits<{
   /** Bekor qilingan post matni yo'qolmasin: formaga qaytadi */
   (e: "restore", post: ScheduledPost): void;
   (e: "error", message: string): void;
}>();

const REFRESH_MS = 5000;

const scheduled = ref<ScheduledPost[]>([]);
const broadcasts = ref<BroadcastItem[]>([]);
const confirm = ref<ConfirmState | null>(null);
let timer: ReturnType<typeof setTimeout> | undefined;

function broadcastResult(item: BroadcastItem) {
   if (!item.finished_at) return `Yuborilmoqda: ${num(item.sent + item.failed)} / ${num(item.total)}`;
   return `${num(item.sent)} kishiga yetdi${item.failed ? `, ${num(item.failed)} tasiga yetmadi` : ""}`;
}

function targetsLabel(post: ScheduledPost) {
   const audience = props.audiences.find((item) => item.value === post.audience);
   const places = [
      post.targets.includes("channel") && "kanalga",
      post.targets.includes("bot") && `botga${audience && audience.value !== "all" ? ` (${audience.label.toLowerCase()})` : ""}`,
   ];
   return joinParts(places.filter(Boolean).join(" va "), post.has_photo && "rasmli");
}

/** Yuborilayotgani bo'lsa, tugaguncha o'zi yangilanib turadi */
async function load() {
   clearTimeout(timer);
   try {
      const [posts, sent] = await Promise.all([PostRepo.scheduled(), PostRepo.broadcasts()]);
      scheduled.value = posts.data;
      broadcasts.value = sent.data;
   } catch (exception) {
      console.error("Postlar tarixi yuklanmadi.", exception);
      return;
   }
   if (broadcasts.value.some((item) => !item.finished_at) || scheduled.value.some((post) => post.status === "sending")) {
      timer = setTimeout(load, REFRESH_MS);
   }
}

function askCancel(post: ScheduledPost) {
   const waiting = post.status === "waiting";
   confirm.value = {
      title: waiting ? "Bu post yuborilmasinmi?" : "Post formaga qaytarilsinmi?",
      description: waiting ? `${formatDateTime(post.publish_at)} da yuborilishi kerak edi.` : undefined,
      note: `Matni yuqoridagi formaga qaytadi${post.has_photo ? ", rasmni esa qayta qo'shasiz" : ""}.`,
      confirmText: waiting ? "Yuborilmasin" : "Qaytarish",
      run: async () => {
         try {
            await PostRepo.cancelScheduled(post.id);
            emit("restore", post);
         } catch (exception) {
            emit("error", errorMessage(exception, "Bekor qilib bo'lmadi."));
         }
         await load();
      },
   };
}

onMounted(load);
onBeforeUnmount(() => clearTimeout(timer));
defineExpose({ load });
</script>
