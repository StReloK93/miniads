import { createApp } from "vue";
import { createPinia } from "pinia";
import App from "@admin/AdminApp.vue";
import router from "@admin/router";
import { useAuth } from "@shared/store/useAuth";
import { initTheme } from "@shared/composables/useTheme";
import "@shared/css/ui.scss";
import { isTMA } from "@tma.js/bridge";
import { setupTelegramSafeArea } from "@shared/modules/telegramSafeArea";
import { i18n } from "@shared/i18n";
import { setupStaleChunkReload } from "@shared/modules/staleChunks";
import { setupTelegramBackButton } from "@admin/modules/telegramBack";
// Admin fonining ranglari: adminApp.css, --z-background
initTheme({ light: "#ffffff", dark: "#0b0f19" });
if (isTMA()) setupTelegramSafeArea();
const app = createApp(App);
app.use(createPinia());
// Admin panel o'zbekcha; umumiy komponentlar (modal, forma) ham i18n'dan foydalanadi
app.use(i18n);
setupStaleChunkReload(router);

// 3. Asosiy yuklanish logikasi (Auth + Mount)
const initApp = async () => {
   const authStore = useAuth();
   try {
      await authStore.getUser();
   } catch (error) {
      console.error("Admin sessionini tiklab bo'lmadi.", error);
      window.location.replace("/");
      return;
   }

   if (authStore.user?.role !== "admin") {
      window.location.replace("/");
      return;
   }

   app.use(router).mount("#app");
   // Telegram'ning tepadagi "orqaga" tugmasi admin panelda ham ishlasin
   setupTelegramBackButton(router);
};

initApp();
