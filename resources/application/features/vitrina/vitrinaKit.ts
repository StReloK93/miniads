import { Building2, Images, ReceiptText, Store, UtensilsCrossed } from "lucide-vue-next";
import { isTMA, postEvent } from "@tma.js/bridge";
import { formatProductPrice } from "@shared/modules/formatters";
import { t } from "@shared/i18n";
import type { IVitrinaItem, VitrinaType } from "@shared/types";

/**
 * Vitrina turlari: belgisi, rangi va mahsulotlar qanday ko'rinishi.
 * grid — rasmli kartalar (do'kon, portfolio, uylar), list — ixcham ro'yxat (menyu, narxnoma).
 */
export const VITRINA_TYPES: Record<VitrinaType, { icon: typeof Store; tone: string; layout: "grid" | "list" }> = {
   shop: { icon: Store, tone: "59 130 246", layout: "grid" },
   menu: { icon: UtensilsCrossed, tone: "245 158 11", layout: "list" },
   portfolio: { icon: Images, tone: "139 92 246", layout: "grid" },
   pricelist: { icon: ReceiptText, tone: "20 184 166", layout: "list" },
   realty: { icon: Building2, tone: "236 72 153", layout: "grid" },
};

export const VITRINA_TYPE_KEYS = Object.keys(VITRINA_TYPES) as VitrinaType[];

/** Egasiga ko'rinadigan holat: so'z (i18n kaliti) va rangi — profil qatori va "Vitrinalarim" ro'yxatida */
export const VITRINA_STATUS = {
   approved: { label: "profile.tiles.vitrinaOpen", class: "text-[#15803D] font-semibold" },
   pending: { label: "profile.tiles.vitrinaPending", class: "text-[#B45309] font-medium" },
   rejected: { label: "profile.tiles.vitrinaRejected", class: "text-(--z-danger) font-medium" },
} as const;

export function storageUrl(path: string | null | undefined): string | null {
   return path ? `/storage/${path}` : null;
}

/**
 * "45 000 so'm / porsiya", "60 000 so'mdan", "Kelishiladi"; narxsiz (portfolio) — bo'sh satr.
 * withUnit: false — birliksiz (kartadagi narx belgisi: birlik alohida, nom ostida yoziladi)
 */
export function itemPrice(item: IVitrinaItem, { withUnit: includeUnit = true } = {}): string {
   if (item.price_mode === "negotiable") return t("vitrina.negotiable");
   if (item.price_mode === "none" || item.price === null) return "";

   const price = formatProductPrice(item.price, item.price_type ?? undefined);
   const withUnit = includeUnit && item.unit ? `${price} / ${item.unit}` : price;
   return item.price_mode === "from" ? t("vitrina.priceFrom", { price: withUnit }) : withUnit;
}

/** Telefon raqamiga qo'ng'iroq (bazada 93-123-45-67 ko'rinishida) */
export function callPhone(phone: string) {
   const digits = phone.replace(/\D/g, "");
   const full = digits.length === 9 ? `+998${digits}` : phone;
   if (isTMA()) window.open(`tel:${full}`);
   else window.location.href = `tel:${full}`;
}

/** Telegram'da yozish; text — tayyor xabar ("«Divan» haqida so'ramoqchi edim") */
export function openTelegram(username: string, text?: string) {
   const path = `${username.replace(/^@/, "")}${text ? `?text=${encodeURIComponent(text)}` : ""}`;
   // iOS'da path_full "/" bilan boshlanmasa havola ochilmaydi (Android kechiradi)
   if (isTMA()) postEvent("web_app_open_tg_link", { path_full: `/${path}` });
   else window.open(`https://t.me/${path}`, "_blank", "noopener");
}

export function openUrl(url: string) {
   if (isTMA()) postEvent("web_app_open_link", { url });
   else window.open(url, "_blank", "noopener");
}

/**
 * Ish vaqti ("09:00–18:00", FieldTimeRange) bo'yicha hozir ochiqmi. Tungi oraliq (22:00–02:00) ham hisoblanadi.
 * null — ish vaqti yozilmagan yoki tushunarsiz.
 */
export function openState(workHours: string | null | undefined, now = new Date()): "open" | "closed" | null {
   const match = workHours?.match(/(\d{1,2}):(\d{2})\s*[–—-]\s*(\d{1,2}):(\d{2})/);
   if (!match) return null;
   const [from, to] = [Number(match[1]) * 60 + Number(match[2]), Number(match[3]) * 60 + Number(match[4])];
   const minutes = now.getHours() * 60 + now.getMinutes();
   if (from === to) return "open";
   const isOpen = from < to ? minutes >= from && minutes < to : minutes >= from || minutes < to;
   return isOpen ? "open" : "closed";
}
