import { RouteRecordRaw } from "vue-router";
import Admin from "@admin/pages/AdminLayout.vue";
export const routes: RouteRecordRaw[] = [
   {
      path: "/admin",
      component: Admin,
      redirect: { name: "admin-home" },
      children: [
         {
            path: "",
            component: () => import("@admin/pages/AdminHomePage.vue"),
            name: "admin-home",
         },
         {
            path: "categories",
            component: () => import("@admin/pages/AdminCategoriesPage.vue"),
            name: "admin-categories",
         },
         {
            path: "products",
            component: () => import("@admin/pages/AdminProductsPage.vue"),
            name: "admin-products",
         },
         {
            path: "users",
            component: () => import("@admin/pages/AdminUsersPage.vue"),
            name: "admin-users",
         },
         {
            path: "vitrinas",
            component: () => import("@admin/pages/AdminVitrinasPage.vue"),
            name: "admin-vitrinas",
         },
         {
            path: "activity",
            component: () => import("@admin/pages/AdminActivityPage.vue"),
            name: "admin-activity",
         },
         {
            path: "category-stats",
            component: () => import("@admin/pages/AdminCategoryStatsPage.vue"),
            name: "admin-category-stats",
         },
         {
            path: "process",
            component: () => import("@admin/pages/AdminProcessPage.vue"),
            name: "admin-process",
         },
         {
            path: "search-stats",
            component: () => import("@admin/pages/AdminSearchStatsPage.vue"),
            name: "admin-search-stats",
         },
         {
            path: "moderation",
            component: () => import("@admin/pages/AdminModerationPage.vue"),
            name: "admin-moderation",
         },
         {
            path: "bot",
            component: () => import("@admin/pages/AdminBotPage.vue"),
            name: "admin-bot",
         },
         {
            path: "channel-post",
            component: () => import("@admin/pages/AdminChannelPostPage.vue"),
            name: "admin-channel-post",
         },
         {
            path: "parameter",
            component: () => import("@admin/pages/AdminParametersPage.vue"),
            name: "admin-parameters",
         },
         {
            path: "districts",
            component: () => import("@admin/pages/AdminReferencePage.vue"),
            props: { kind: "districts" },
            name: "admin-districts",
         },
         {
            path: "price-types",
            component: () => import("@admin/pages/AdminReferencePage.vue"),
            props: { kind: "price-types" },
            name: "admin-price-types",
         },
      ],
   },
];
