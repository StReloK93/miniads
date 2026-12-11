<template>
   <section class="grid grid-rows-[auto_1fr_auto]">
      <aside class="pb-3 mb-3 border-b border-(--z-border) -mx-4 px-4">
         <div class="flex items-center gap-2">
            <PageBackButton :fallback="{ name: 'profile' }" />
            <h1 class="grow text-[20px] font-bold">{{ $t("vitrina.mineList") }}</h1>
         </div>
      </aside>

      <!-- Kartalar soyasi chetda kesilmasin: aylanadigan qism sahifa chetigacha, ichida odatdagi oraliq -->
      <main class="-mx-4 px-4 pt-1 pb-6 overflow-y-auto no-scrollbar">
         <div v-if="isLoading" class="card divide-y divide-(--z-border)" aria-hidden="true">
            <div v-for="n in 2" :key="n" class="row">
               <span class="skeleton block size-11 shrink-0 rounded-full!"></span>
               <span class="grow flex flex-col gap-1.5">
                  <span class="skeleton block h-3.5 w-3/5 rounded-full!"></span>
                  <span class="skeleton block h-3 w-2/5 rounded-full!"></span>
               </span>
            </div>
         </div>

         <ul v-else class="card divide-y divide-(--z-border)">
            <li v-for="vitrina in vitrinas" :key="vitrina.id">
               <RouterLink :to="{ name: 'my-vitrina', params: { id: vitrina.id } }" class="row">
                  <VitrinaAvatar :vitrina="vitrina" class="size-11 text-base" />
                  <span class="min-w-0 grow">
                     <span class="flex items-center gap-1 text-[15px] font-semibold leading-tight">
                        <span class="truncate">{{ vitrina.name }}</span>
                        <VitrinaVerified v-if="vitrina.is_verified" class="size-4" />
                     </span>
                     <span class="block mt-0.5 text-[12px] text-(--z-muted-text) truncate">
                        {{ $t(`services.kinds.${vitrina.type}`) }} · {{ $t("vitrina.itemsTotal", { n: vitrina.items_count ?? 0 }, vitrina.items_count ?? 0) }}
                     </span>
                  </span>
                  <span class="shrink-0 text-[13px]" :class="VITRINA_STATUS[vitrina.status ?? 'pending'].class">
                     {{ $t(VITRINA_STATUS[vitrina.status ?? "pending"].label) }}
                  </span>
                  <ChevronRight class="size-4 shrink-0 text-(--z-muted-text) opacity-60" />
               </RouterLink>
            </li>
         </ul>
      </main>

      <!-- Pastda: yangi vitrina (chegaragacha) va chegara haqida sokin izoh -->
      <footer v-if="!isLoading" class="-mx-4 px-4 pt-3 border-t border-(--z-border) bg-(--z-card)">
         <BaseButton v-if="canAdd" class="w-full" @click="router.push({ name: 'my-vitrina' })">
            <template #icon><Plus class="size-4.5 mr-1.5" /></template>
            {{ $t("vitrina.addAnother") }}
         </BaseButton>
         <p class="py-2 text-center text-xs text-(--z-muted-text)">{{ $t("vitrina.limitHint", { max }) }}</p>
      </footer>
   </section>
</template>

<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { ChevronRight, Plus } from "lucide-vue-next";
import PageBackButton from "@/layouts/PageBackButton.vue";
import BaseButton from "@shared/ui/BaseButton.vue";
import VitrinaRepo from "@shared/entities/Vitrina/VitrinaRepo";
import type { IVitrina } from "@shared/types";
import VitrinaAvatar from "@/features/vitrina/VitrinaAvatar.vue";
import VitrinaVerified from "@/features/vitrina/VitrinaVerified.vue";
import { errorMessage } from "@/features/vitrina/vitrinaForm";
import { VITRINA_STATUS } from "@/features/vitrina/vitrinaKit";

const router = useRouter();
const vitrinas = ref<IVitrina[]>([]);
const max = ref(3);
const isLoading = ref(true);
const canAdd = computed(() => vitrinas.value.length < max.value);

onMounted(async () => {
   try {
      const { data } = await VitrinaRepo.mineList();
      vitrinas.value = data.vitrinas;
      max.value = data.max;
      // Hali vitrina yo'q — ro'yxat o'rniga to'g'ridan-to'g'ri yaratishga
      if (!data.vitrinas.length) router.replace({ name: "my-vitrina" });
   } catch (error) {
      alert(errorMessage(error));
   } finally {
      isLoading.value = false;
   }
});
</script>

<style scoped>
.card {
   overflow: hidden;
   border: 1px solid var(--z-border);
   border-radius: 16px;
   background: var(--z-card);
}

.row {
   display: flex;
   width: 100%;
   align-items: center;
   gap: 0.75rem;
   padding: 0.75rem 0.875rem 0.75rem 0.75rem;

   &:active {
      background: var(--z-muted);
   }
}
</style>
