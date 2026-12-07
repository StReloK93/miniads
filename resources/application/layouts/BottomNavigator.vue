<template>
   <nav class="bottom-nav flex items-center gap-0.5 p-1 rounded-full">
      <!-- Tablar teng kenglikda; markazda "Joylash" (FAB) -->
      <RouterLink
         v-for="item in items"
         :key="item.name"
         :to="{ name: item.name }"
         :aria-label="item.iconOnly ? $t('common.postAd') : undefined"
         :class="item.iconOnly ? 'shrink-0 px-1' : 'flex-1 min-w-0'"
      >
         <!-- Faolda faqat rang o'zgaradi, qalinlik emas — yozuv kengayib "sakramaydi" -->
         <span
            v-if="!item.iconOnly"
            :class="isActive(item) ? 'text-(--z-foreground)' : 'text-(--z-muted-text)'"
            class="w-full min-h-12 flex flex-col items-center justify-center gap-1 px-1 rounded-[1.375rem] text-[11px] font-semibold leading-none whitespace-nowrap transition-colors duration-150 ease-out active:bg-(--z-muted)"
         >
            <span class="relative">
               <component :is="item.icon" class="size-5.5" :stroke-width="isActive(item) ? 2.4 : 2" />
               <!-- Muddati tugayotgan e'lon yoki administratsiyadan o'qilmagan xabar: ekranni to'smaydi, faqat nuqta -->
               <span
                  v-if="item.name === 'profile' && hasAlert"
                  class="absolute -top-0.5 -right-1 size-2.5 rounded-full bg-(--z-danger) ring-2 ring-(--z-card)"
                  role="status"
                  :aria-label="$t('nav.alertHint')"
               />
            </span>
            <span class="max-w-full truncate">{{ $t(item.label ?? "") }}</span>
         </span>
         <span
            v-else
            class="z-fab flex items-center justify-center size-13 rounded-full -translate-y-3 transition-transform duration-150 ease-out active:scale-90"
         >
            <component :is="item.icon" class="size-5.5" stroke-width="2.5" />
         </span>
      </RouterLink>
   </nav>
</template>

<script lang="ts" setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import { House, Plus, Megaphone, Store, User } from "lucide-vue-next";
import { useAdminMessages } from "@/features/notifications/useAdminMessages";
import { useProfileSummary } from "@/features/profile/useProfileSummary";

const route = useRoute();
const { unreadCount } = useAdminMessages();
const { hasExpiring } = useProfileSummary();

const hasAlert = computed(() => unreadCount.value > 0 || hasExpiring.value);

type NavItem = { name: string; label?: string; icon: typeof House; iconOnly?: boolean; also?: string[] };

const items: NavItem[] = [
   { name: "home", label: "nav.home", icon: House },
   { name: "ads", label: "nav.ads", icon: Megaphone, also: ["category", "categories"] },
   { name: "create-select-category", icon: Plus, iconOnly: true },
   { name: "vitrinas", label: "nav.services", icon: Store },
   // E'lonlarim va Sevimlilar endi Profil ichida (plitkalar)
   { name: "profile", label: "nav.profile", icon: User, also: ["my-ads", "favorites"] },
];

function isActive(item: NavItem) {
   const name = String(route.name ?? "");
   return name === item.name || !!item.also?.includes(name);
}
</script>

<style scoped>
/* Tekis oq panel: shishasiz, ingichka chegara va yumshoq soya */
.bottom-nav {
   border: 1px solid var(--z-border);
   background: var(--z-card);
   box-shadow: 0 8px 24px -10px rgb(15 23 42 / 0.18);
}
</style>
