<template>
   <!-- Ro'yxat qatori: avatar, nom + belgi, "Ochiq · Kafe · 07:00–15:00", o'ngda qora qo'ng'iroq tugmasi -->
   <div class="flex items-center gap-3 px-3 min-h-16">
      <RouterLink :to="{ name: 'vitrina', params: { slug: vitrina.slug } }" class="row-link">
         <VitrinaAvatar :vitrina="vitrina" class="size-10 text-[15px]" />
         <span class="min-w-0 grow">
            <span class="flex items-center gap-1 text-[15px] font-semibold leading-tight">
               <span class="truncate">{{ vitrina.name }}</span>
               <VitrinaVerified v-if="vitrina.is_verified" class="size-4" />
            </span>
            <span class="block mt-0.5 text-[12px] text-(--z-muted-text) truncate">
               <template v-if="state === 'open'"><span class="text-[#15803D] font-semibold">{{ $t("services.open") }}</span> · </template>
               <template v-else-if="state === 'closed'"><span class="font-medium">{{ $t("services.closed") }}</span> · </template>
               {{ $t(`services.kinds.${vitrina.type}`) }}
               <template v-if="vitrina.work_hours"> · {{ vitrina.work_hours }}</template>
               <template v-else-if="vitrina.district?.name"> · {{ vitrina.district.name }}</template>
            </span>
         </span>
      </RouterLink>
      <button
         v-if="vitrina.phone"
         type="button"
         class="size-10 shrink-0 grid place-items-center rounded-full bg-(--z-primary) text-(--z-primary-foreground) cursor-pointer transition-transform duration-150 ease-out active:scale-92"
         :aria-label="$t('services.call', { name: vitrina.name })"
         @click="call"
      >
         <Phone class="size-4.5" />
      </button>
   </div>
</template>

<script setup lang="ts">
import { computed } from "vue";
import { Phone } from "lucide-vue-next";
import VitrinaAvatar from "@/features/vitrina/VitrinaAvatar.vue";
import VitrinaVerified from "@/features/vitrina/VitrinaVerified.vue";
import { callPhone, openState } from "@/features/vitrina/vitrinaKit";
import { track } from "@/modules/activity";
import type { IVitrina } from "@shared/types";

const props = defineProps<{ vitrina: IVitrina }>();

const state = computed(() => openState(props.vitrina.work_hours));

function call() {
   if (!props.vitrina.phone) return;
   track("contact_phone", `v${props.vitrina.id}`);
   callPhone(props.vitrina.phone);
}
</script>

<style scoped>
.row-link {
   display: flex;
   min-width: 0;
   flex: 1;
   align-items: center;
   gap: 0.75rem;
   padding: 0.75rem 0;
   border-radius: 12px;
   transition: opacity 150ms ease-out;

   &:active {
      opacity: 0.6;
   }
}
</style>
