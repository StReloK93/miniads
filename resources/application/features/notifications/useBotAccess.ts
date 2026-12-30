import { isTMA, on, postEvent } from "@tma.js/bridge";
import { useAuth } from "@shared/store/useAuth";
import ProfileRepo from "@shared/entities/Profile/ProfileRepo";

const ASKED_KEY = "bot_access_asked_at";
const ASK_AGAIN_MS = 7 * 24 * 60 * 60 * 1000;

/** Taklifni yaqinda ko'rganmi; ko'rmagan bo'lsa — hozir ko'rdi deb belgilaydi */
function wasAskedRecently(): boolean {
   try {
      if (Date.now() - Number(localStorage.getItem(ASKED_KEY) ?? 0) < ASK_AGAIN_MS) return true;
      localStorage.setItem(ASKED_KEY, String(Date.now()));
      return false;
   } catch {
      // Xotira yopiq bo'lsa eslab qololmaymiz — har safar so'rab bezovta qilmaymiz
      return true;
   }
}

/**
 * Bot foydalanuvchiga faqat ruxsat bergandan (yoki /start bosgandan) keyin yoza oladi.
 * Ruxsat Telegram'ning o'z oynasi bilan so'raladi; allaqachon berilgan bo'lsa oyna chiqmaydi.
 */
export function useBotAccess() {
   const authStore = useAuth();

   function requestFromTelegram(): Promise<boolean> {
      return new Promise((resolve) => {
         const off = on("write_access_requested", ({ status }) => {
            off();
            resolve(status === "allowed");
         });
         postEvent("web_app_request_write_access");
      });
   }

   /** true — bot xabar yubora oladi */
   async function ensureWriteAccess(): Promise<boolean> {
      if (authStore.user?.bot_can_message) return true;
      // Brauzerda so'rab bo'lmaydi — foydalanuvchi botni o'zi ochib /start bosishi kerak
      if (!isTMA()) return false;

      const allowed = await requestFromTelegram();
      if (allowed) {
         const { data } = await ProfileRepo.writeAccess(true);
         authStore.user = data;
      }
      return allowed;
   }

   /**
    * Yo'l-yo'lakay taklif: e'lon joylangach yoki sevimliga qo'shilgach — bot xabarining foydasi ayni shu payt tushunarli.
    * Rad etilsa haftada bir martadan ko'p so'ralmaydi; asosiy amalni kutdirmaydi va to'xtatmaydi.
    */
   function suggestWriteAccess() {
      if (!authStore.user || authStore.user.bot_can_message || !isTMA() || wasAskedRecently()) return;
      ensureWriteAccess().catch((error) => console.error("Bot access request failed.", error));
   }

   return { ensureWriteAccess, suggestWriteAccess };
}
