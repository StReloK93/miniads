<template>
   <AdminSheet :open="open" :title="product ? 'Muallifga xabar' : 'Xabar yozish'" :subtitle="joinParts(recipient?.name, product?.title)" @close="emit('close')">
      <p v-if="error" class="adm-alert" role="alert">{{ error }}</p>
      <AdminTabs :model-value="type" :tabs="TYPES" @update:model-value="(value) => (type = value as MessageType)" />

      <!-- Tayyor matnlar: bosilsa maydonga tushadi, keyin tahrirlash mumkin -->
      <div class="adm-options">
         <button v-for="template in templates" :key="template.label" type="button" class="adm-option" @click="useTemplate(template)">
            {{ template.label }}
         </button>
      </div>

      <label class="adm-field">
         <textarea v-model="body" rows="5" maxlength="2000" class="adm-input" aria-label="Xabar matni" placeholder="Nima noto'g'ri va qanday tuzatish kerak" />
         <small>Bot orqali boradi, ilovada Profil ichida ham turadi.</small>
      </label>

      <!-- Avval yuborilganlar: takror yozmaslik va o'qilganini bilish uchun -->
      <AdminFold v-if="history.length" title="Avval yuborilgan" :value="`${history.length} ta`">
         <ul class="adm-list">
            <li v-for="item in history" :key="item.id" class="adm-row">
               <span class="adm-row-main">
                  <span class="adm-row-title is-wrap font-normal!">{{ item.body }}</span>
                  <span class="adm-row-meta is-wrap">
                     {{ joinParts(formatDateTime(item.created_at), item.read_at ? "ilovada o'qilgan" : "ilovada hali o'qilmagan", !item.telegram_sent && "botga yetmagan") }}
                  </span>
               </span>
            </li>
         </ul>
      </AdminFold>

      <template #actions>
         <BaseButton severity="secondary" @click="emit('close')">Bekor qilish</BaseButton>
         <BaseButton :loading="sending" :disabled="body.trim().length < 3" @click="send">Yuborish</BaseButton>
      </template>
   </AdminSheet>
</template>

<script setup lang="ts">
import { computed, ref, watch } from "vue";
import AdminFold from "@admin/components/AdminFold.vue";
import AdminSheet from "@admin/components/AdminSheet.vue";
import AdminTabs from "@admin/components/AdminTabs.vue";
import AdminRepo, { type AdminMessageItem } from "@admin/entities/AdminRepo";
import BaseButton from "@shared/ui/BaseButton.vue";
import { errorMessage } from "@admin/modules/errors";
import { joinParts } from "@admin/modules/format";
import { formatDateTime } from "@shared/modules/formatters";

type MessageType = "warning" | "info";

const props = defineProps<{
   open: boolean;
   recipient: { id: number; name: string } | null;
   /** Berilsa — shu e'lon haqida (xabarda e'lon nomi va "E'lonni ochish" tugmasi bo'ladi) */
   product?: { id: number; title: string } | null;
}>();

const emit = defineEmits<{
   (e: "close"): void;
   (e: "sent", message: string): void;
}>();

const TYPES: { value: MessageType; label: string }[] = [
   { value: "warning", label: "Ogohlantirish" },
   { value: "info", label: "Tushuntirish" },
];

const AD_TEMPLATES: { label: string; type: MessageType; text: string }[] = [
   { label: "Rasm", type: "warning", text: "E'loningizdagi rasmlar mahsulotga mos emas yoki sifatsiz. Iltimos, haqiqiy va aniq rasmlarni qo'ying." },
   { label: "Narx", type: "warning", text: "E'loningizdagi narx noto'g'ri ko'rinadi. Iltimos, haqiqiy narxni yozing yoki bo'sh qoldiring («Kelishiladi»)." },
   { label: "Kategoriya", type: "info", text: "E'loningiz noto'g'ri bo'limga joylangan. Iltimos, mos bo'limga qayta joylang — shunda uni ko'proq odam ko'radi." },
   { label: "Takror", type: "warning", text: "Bir xil e'lonni qayta-qayta joylamang. Eskisini «Uzaytirish» tugmasi bilan lenta boshiga chiqarishingiz mumkin." },
   { label: "Ma'lumot kam", type: "info", text: "E'loningizga batafsilroq ma'lumot qo'shing (holati, o'lchami, manzil) — xaridorlar tezroq bog'lanadi." },
   { label: "Qoidaga zid", type: "warning", text: "E'loningiz platforma qoidalariga zid. Iltimos, uni tuzating, aks holda o'chiriladi." },
];
const USER_TEMPLATES = AD_TEMPLATES.filter((template) => ["Takror", "Qoidaga zid"].includes(template.label));

const templates = computed(() => (props.product ? AD_TEMPLATES : USER_TEMPLATES));

const type = ref<MessageType>("warning");
const body = ref("");
const sending = ref(false);
const error = ref("");
const history = ref<AdminMessageItem[]>([]);

function useTemplate(template: (typeof AD_TEMPLATES)[number]) {
   type.value = template.type;
   body.value = template.text;
}

// Har ochilganda toza forma va shu foydalanuvchiga yozilgan tarix
watch(
   () => [props.open, props.recipient?.id] as const,
   async ([open, recipientId]) => {
      if (!open || !recipientId) return;
      type.value = "warning";
      body.value = "";
      error.value = "";
      history.value = [];
      try {
         history.value = (await AdminRepo.userMessages(recipientId)).data;
      } catch {
         // Tarix yuklanmasa ham xabar yozish mumkin
      }
   },
);

async function send() {
   if (!props.recipient) return;
   sending.value = true;
   error.value = "";
   try {
      const { data } = await AdminRepo.sendMessage({
         ...(props.product ? { product_id: props.product.id } : { user_id: props.recipient.id }),
         type: type.value,
         body: body.value.trim(),
      });
      emit("sent", data.message);
      emit("close");
   } catch (exception) {
      error.value = errorMessage(exception, "Xabarni yuborib bo'lmadi.");
   } finally {
      sending.value = false;
   }
}
</script>
