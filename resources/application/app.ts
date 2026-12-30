import { createApp } from "vue";
import { createPinia } from "pinia";
import { isTMA, retrieveRawInitData, retrieveLaunchParams, postEvent } from "@tma.js/bridge";
import App from "@/App.vue";
import router from "@/router";
import { setupTMAUI } from "@/modules/InitApp";
import { useAuth } from "@shared/store/useAuth";
import { initTheme } from "@shared/composables/useTheme";
import { applyLocale, detectLocale, i18n } from "@shared/i18n";
import { api } from "@shared/composables/useFetch";
import { reportClientError } from "@shared/modules/clientErrors";
import { isStaleChunkError, setupStaleChunkReload } from "@shared/modules/staleChunks";
import { startActivityTracking, track } from "@/modules/activity";
import "@shared/css/ui.scss";

initTheme();

// Til: tanlangani → Telegram tili (tizim) → brauzer. Birinchi so'rovdan oldin — server ham shu tilda javob bersin
let telegramLanguage: string | undefined;
try {
   telegramLanguage = isTMA() ? retrieveLaunchParams().tgWebAppData?.user?.language_code : undefined;
} catch {
   telegramLanguage = undefined;
}
applyLocale(detectLocale(telegramLanguage));
// Server xato xabarlarida qayerdan kirilgani ko'rinsin (Telegram mini app yoki brauzer)
api.defaults.headers.common["X-Client"] = isTMA() ? "telegram" : "browser";
startActivityTracking();

const app = createApp(App);
// Kutilmagan JS xatolari ham admin chatiga borsin (bir xili bir marta)
app.config.errorHandler = (error: any, _instance, info) => {
   // Yangi versiya joylangandan keyingi eski fayl xatosi — sahifa o'zi yangilanadi (setupStaleChunkReload)
   if (isStaleChunkError(error)) return;
   console.error(error);
   reportClientError("js", error?.message ?? String(error), { info, stack: String(error?.stack ?? "").slice(0, 800) });
};
window.addEventListener("unhandledrejection", (event) => {
   // So'rov xatolari o'z joyida ko'rsatiladi/yuboriladi — bu yerda faqat kod xatolari
   if (event.reason?.isAxiosError || isStaleChunkError(event.reason)) return;
   reportClientError("js", event.reason?.message ?? String(event.reason), {
      stack: String(event.reason?.stack ?? "").slice(0, 800),
   });
});
app.use(createPinia());
app.use(i18n);
const authStore = useAuth();
setupStaleChunkReload(router);

const initApp = async () => {
   let userData: ReturnType<typeof retrieveLaunchParams> | null = null;
   let startRoute: Parameters<typeof router.push>[0] | null = null;
   // Bot xabaridan admin panelga (startapp=admin_reported): admin — alohida ilova, kirishdan keyin to'liq o'tiladi
   let startUrl: string | null = null;

   // Botdagi "📢 E'lon qo'yish" tugmasi saytni ?open=create bilan ochadi — darhol e'lon joylash sahifasi
   if (new URLSearchParams(window.location.search).get("open") === "create") {
      startRoute = { name: "create-select-category" };
   }

   try {
      const tma = isTMA();

      if (tma) {
         postEvent("web_app_request_fullscreen");
         setupTMAUI();
         const initData = retrieveRawInitData();
         const launchParams = retrieveLaunchParams();
         userData = launchParams;
         const startParam = launchParams.tgWebAppStartParam;
         const productStartParam = /^product_(\d+)$/.exec(startParam ?? "");
         const savedSearchParam = /^ss_(\d+)$/.exec(startParam ?? "");
         // Kanaldagi jonli post tugmalari: cat_ID — e'lonlar sahifasi, cats_ID — ichki bo'limlari bor kategoriya.
         // Kanal postidagi "Shunga o'xshash" tugmasi: like_ID (xuddi cat_ kabi ochiladi, statistikada alohida ko'rinadi)
         const categoryParam = /^(?:cat|like)_(\d+)$/.exec(startParam ?? "");
         const categoryTreeParam = /^cats_(\d+)$/.exec(startParam ?? "");
         // Ulashilgan vitrina: v_<slug> (slug — lotin harflari, raqam va "-")
         const vitrinaParam = /^v_([a-z0-9-]+)$/.exec(startParam ?? "");
         // Bot xabaridan o'z vitrinasini tahrirlash: my_vitrina_ID
         const myVitrinaParam = /^my_vitrina(?:_(\d+))?$/.exec(startParam ?? "");
         // Qayerdan kirildi: kanal/ulashilgan e'lon havolasi (product), bot xabari (ss, my_ads), vitrina (v), oddiy ochilish (direct)
         track("app_open", vitrinaParam ? "v" : startParam ? startParam.replace(/_\d+$/, "") : "direct");
         if (vitrinaParam) {
            startRoute = { name: "vitrina", params: { slug: vitrinaParam[1] } };
         } else if (productStartParam) {
            startRoute = { name: "product-id", params: { id: productStartParam[1] } };
         } else if (savedSearchParam) {
            startRoute = { name: "home", query: { saved: savedSearchParam[1] } };
         } else if (categoryParam) {
            startRoute = { name: "category", params: { id: categoryParam[1] } };
         } else if (categoryTreeParam) {
            startRoute = { name: "categories", query: { category_id: categoryTreeParam[1] } };
         } else if (startParam === "create") {
            startRoute = { name: "create-select-category" };
         } else if (startParam === "my_ads") {
            startRoute = { name: "my-ads" };
         } else if (myVitrinaParam) {
            // Bot xabari: "Vitrinangiz tasdiqlanmadi" → o'sha vitrinani tahrirlash (eski havola — ro'yxat)
            startRoute = myVitrinaParam[1] ? { name: "my-vitrina", params: { id: myVitrinaParam[1] } } : { name: "my-vitrinas" };
         } else if (startParam === "admin_reported") {
            startUrl = "/admin/products?status=reported";
         } else if (startParam === "admin_vitrinas") {
            startUrl = "/admin/vitrinas?status=pending";
         }

         try {
            await authStore.signInTelegram(initData);
            router.push({ name: "home" });
         } catch (error) {
            console.error("Telegram Mini App authentication failed.", error);
            // Tarmoq uzilishi yoki eskirgan initData: avvalgi saqlangan sessiya bilan davom etamiz
            await authStore.getUser().catch(() => {});
         }
      } else {
         track("app_open", "browser");
         try {
            await authStore.getUser();
         } catch (error) {
            console.error("Unable to restore the signed-in user.", error);
         }

         const isLocalhost = ["localhost", "127.0.0.1", "::1"].includes(window.location.hostname);

         if (isLocalhost && !authStore.user) {
            try {
               await authStore.testAuth();
               router.push({ name: "home" });
            } catch (error) {
               console.error("Development authentication failed.", error);
            }
         }
      }
   } catch (error) {
      console.error("Application startup initialization failed.", error);
   } finally {
      app.use(router).provide("userData", userData).mount("#app");

      try {
         await router.isReady();

         // Bot havolasi (startapp=product_123 / create): bosh sahifa ustiga ochamiz (replace emas),
         // shunda "orqaga" bosilganda foydalanuvchi bosh sahifaga qaytadi
         if (startUrl && authStore.user?.role === "admin") {
            window.location.href = startUrl;
         } else if (startRoute) {
            await router.push(startRoute);
         }
      } catch (error) {
         console.error("Application initial navigation failed.", error);
      }
   }
};

initApp();
