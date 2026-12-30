import type { Component } from "vue";
import { CalendarDays, ChartNoAxesColumn, FileText, Send, Settings2, Users } from "lucide-vue-next";

export type AdminLink = { name: string; label: string; hint?: string };
export type AdminSection = { label: string; icon: Component; links: AdminLink[] };

/**
 * Admin panelning yagona menyusi. Yon panel (kompyuter), pastki panel (telefon) va sahifa tepasidagi tablar
 * shu ro'yxatdan chiziladi: yangi sahifa bo'lsa — bitta bo'limga tab bo'lib qo'shiladi, menyu uzaymaydi.
 */
export const SECTIONS: AdminSection[] = [
   { label: "Bugun", icon: CalendarDays, links: [{ name: "admin-home", label: "Bugun" }] },
   {
      label: "E'lonlar",
      icon: FileText,
      links: [
         { name: "admin-products", label: "Ro'yxat" },
         { name: "admin-import", label: "Qo'shish" },
         { name: "admin-bot", label: "Avtomatik" },
         { name: "admin-vitrinas", label: "Vitrinalar" },
      ],
   },
   { label: "Odamlar", icon: Users, links: [{ name: "admin-users", label: "Odamlar" }] },
   {
      label: "Tahlil",
      icon: ChartNoAxesColumn,
      links: [
         { name: "admin-activity", label: "Kirganlar" },
         { name: "admin-process", label: "Qadamlar" },
         { name: "admin-search-stats", label: "Qidiruv" },
         { name: "admin-category-stats", label: "Kategoriya" },
      ],
   },
   { label: "Post", icon: Send, links: [{ name: "admin-channel-post", label: "Post" }] },
   { label: "Sozlama", icon: Settings2, links: [{ name: "admin-settings", label: "Sozlama" }] },
];

/** Kam ishlatiladigan sahifalar: "Sozlama" ichidagi ro'yxat, tepasida "‹ Sozlama" havolasi */
export const SETTINGS: AdminLink[] = [
   { name: "admin-categories", label: "Kategoriyalar", hint: "Bo'limlar va ichki bo'limlar" },
   { name: "admin-parameters", label: "Parametrlar", hint: "E'lon formasidagi maydonlar" },
   { name: "admin-districts", label: "Shaharlar", hint: "Hududlar ro'yxati" },
   { name: "admin-price-types", label: "Narx turlari", hint: "so'm, $ va boshqalar" },
   { name: "admin-moderation", label: "Taqiqlangan so'zlar", hint: "Topilsa, e'lon shikoyatlarga tushadi" },
   { name: "admin-blocked-contacts", label: "Taqiqlangan raqamlar", hint: "Bu raqam bilan e'lon qo'yilmaydi" },
   { name: "admin-instagram", label: "Instagram", hint: "Storylar soni, vaqti va tarixi" },
   { name: "admin-system", label: "Tizim holati", hint: "Avtomatik ishlar va baza nusxasi" },
];

export const settingsPage = (routeName: unknown) => SETTINGS.find((link) => link.name === routeName) ?? null;

/** Sahifa qaysi bo'limga tegishli (menyuda o'shasi belgilanadi) */
export function sectionOf(routeName: unknown): AdminSection {
   if (settingsPage(routeName)) return SECTIONS[SECTIONS.length - 1];
   return SECTIONS.find((section) => section.links.some((link) => link.name === routeName)) ?? SECTIONS[0];
}
