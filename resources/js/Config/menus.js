export const MENUS = [
    {
        name: "Dashboard",
        icon: "fas fa-home",
        route: "dashboard.index",
        roles: ["owner", "admin"],
    },
    {
        type: "divider",
        name: "Management Master Data",
    },
    {
        name: "Master Data Users",
        icon: "fas fa-user-cog",
        roles: ["owner", "admin"],
        children: [
            {
                name: "Users",
                icon: "fas fa-users",
                route: "users.index",
                roles: ["owner", "admin"],
            },
        ],
    },
    {
        name: "Master Data Produk",
        icon: "fas fa-boxes",
        roles: ["owner", "admin"],
        children: [
            {
                name: "Produk",
                icon: "fas fa-box",
                route: "products.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Kategori",
                icon: "fas fa-tags",
                route: "categories.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Supplier",
                icon: "fas fa-truck",
                route: "suppliers.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Sifat Benda",
                icon: "fa fa-flask",
                route: "property-items.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Ukuran Packaging",
                icon: "fa fa-ruler",
                route: "packaging-sizes.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Wadah Packaging",
                icon: "fa fa-box",
                route: "packaging-types.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Repack status",
                icon: "fa fa-retweet",
                route: "repack-status.index",
                roles: ["owner", "admin"],
            },
        ],
    },
    {
        name: "Master Data Transaction",
        icon: "fas fa-exchange-alt",
        roles: ["owner", "admin"],
        children: [
            {
                name: "Packing Level",
                icon: "fas fa-layer-group",
                route: "packaging-size-levels.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Ukuran Packing Type",
                icon: "fas fa-layer-group",
                route: "packaging-size-types.index",
                roles: ["owner", "admin"],
            },
            {
                name: "Resep",
                icon: "fas fa-receipt",
                route: "recipes.index",
                roles: ["owner", "admin"],
            },
        ],
    },
    {
        type: "divider",
        name: "Core SYSTEM",
    },
    {
        name: "Barang Datang",
        icon: "fas fa-truck-loading",
        route: "incoming-goods.index",
        roles: ["owner", "admin"],
    },
    {
        name: "Barang Keluar",
        icon: "fas fa-truck-moving",
        route: "outgoing-goods.index",
        roles: ["owner", "admin"],
    },
    {
        name: "Repack",
        icon: "fas fa-retweet",
        route: "repack.index",
        roles: ["owner", "admin"],
    },
    {
        name: "Produksi",
        icon: "fas fa-industry",
        route: "production.index",
        roles: ["owner", "admin"],
    },

    {
        name: "Stock Opname",
        icon: "fas fa-clipboard-check",
        route: "stock-opnames.index",
        roles: ["owner", "admin"],
    },
    {
        name: "Produk Expired",
        icon: "fas fa-calendar-times",
        route: "product-expired.index",
        roles: ["owner", "admin"],
    },
    {
        name: "Riwayat Transaksi",
        icon: "fas fa-history",
        route: "stock-transactions.index",
        roles: ["owner", "admin"],
    },
    {
        type: "divider",
        name: "SYSTEM",
    },
    {
        name: "Backup Database",
        icon: "fas fa-database",
        route: "database-backups.index",
        roles: ["owner", "admin"],
    },
    {
        name: "Pengaturan",
        icon: "fas fa-cog",
        route: "settings.index",
        roles: ["owner", "admin"],
    },
];
