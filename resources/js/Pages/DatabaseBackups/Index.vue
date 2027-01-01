<script setup>
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout.vue";
import { Head, Link, router } from "@inertiajs/vue3";
import { ref } from "vue";

defineProps({
    backups: Object,
    isOwner: Boolean,
});

const isBackingUp = ref(false);
const statusAlert = ref(null);
const deleteTarget = ref(null);
const deleteFromDrive = ref(false);
const isDeleting = ref(false);

const getXsrfCookie = () => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : "";
};

const getCsrfHeaders = () => {
    const xsrf = getXsrfCookie();
    if (xsrf) {
        return { "X-XSRF-TOKEN": xsrf };
    }

    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? { "X-CSRF-TOKEN": meta.getAttribute("content") || "" } : {};
};

const extractFilename = (response, fallback) => {
    const header = response.headers.get("X-Backup-File-Name");
    if (header) return header;

    const disposition = response.headers.get("Content-Disposition") || "";
    const match = disposition.match(/filename="?([^";]+)"?/i);
    return match ? match[1] : fallback;
};

const runBackup = async () => {
    if (isBackingUp.value) return;

    isBackingUp.value = true;
    statusAlert.value = null;

    try {
        const response = await fetch(route("database-backups.store"), {
            method: "POST",
            headers: {
                ...getCsrfHeaders(),
                "X-Requested-With": "XMLHttpRequest",
                Accept: "application/gzip, application/json",
            },
            credentials: "same-origin",
        });

        if (!response.ok) {
            let message =
                "Maaf, backup belum berhasil dibuat. Silakan coba lagi beberapa saat lagi.";

            if (response.status === 419) {
                message =
                    "Sesi halaman telah diperbarui. Silakan refresh halaman lalu coba lagi.";
            } else if (response.status === 401) {
                message = "Sesi login Anda telah berakhir. Silakan login kembali.";
            } else if (response.status === 403) {
                message =
                    "Anda tidak memiliki akses untuk menjalankan tindakan ini.";
            }

            statusAlert.value = { type: "danger", message };
            return;
        }

        const backupStatus =
            response.headers.get("X-Backup-Status") || "completed";
        const filename = extractFilename(response, "backup.sql.gz");

        const blob = await response.blob();
        const url = window.URL.createObjectURL(blob);
        const link = document.createElement("a");
        link.href = url;
        link.setAttribute("download", filename);
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.URL.revokeObjectURL(url);

        if (backupStatus === "gdrive_failed") {
            statusAlert.value = {
                type: "warning",
                message: `Backup "${filename}" sudah terunduh ke perangkat Anda, namun belum tersimpan ke penyimpanan cloud. Silakan kabari tim teknis jika diperlukan.`,
            };
        } else {
            statusAlert.value = {
                type: "success",
                message: `Backup "${filename}" berhasil dibuat dan sudah diunduh ke perangkat Anda.`,
            };
        }

        router.reload({ only: ["backups"] });
    } catch {
        statusAlert.value = {
            type: "danger",
            message:
                "Terjadi kendala saat membuat backup. Pastikan koneksi internet stabil lalu coba lagi.",
        };
    } finally {
        isBackingUp.value = false;
    }
};

const openDeleteModal = (backup) => {
    deleteTarget.value = backup;
    deleteFromDrive.value = false;
};

const closeDeleteModal = () => {
    if (isDeleting.value) return;
    deleteTarget.value = null;
    deleteFromDrive.value = false;
};

const submitDelete = () => {
    if (!deleteTarget.value || isDeleting.value) return;

    isDeleting.value = true;
    router.delete(route("database-backups.destroy", deleteTarget.value.id), {
        data: {
            delete_from_drive: deleteFromDrive.value ? 1 : 0,
        },
        preserveScroll: true,
        onFinish: () => {
            isDeleting.value = false;
            deleteTarget.value = null;
            deleteFromDrive.value = false;
        },
    });
};

const statusBadge = (status) => {
    const map = {
        completed: { class: "bg-success", label: "Berhasil" },
        gdrive_failed: {
            class: "bg-warning text-dark",
            label: "Tersimpan Lokal",
        },
        failed: { class: "bg-danger", label: "Gagal" },
        processing: { class: "bg-info text-dark", label: "Diproses" },
    };
    return map[status] || { class: "bg-secondary", label: "Diproses" };
};

const formatDateTime = (value) => {
    if (!value) return "-";
    return new Date(value).toLocaleString("id-ID", {
        year: "numeric",
        month: "short",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
    });
};
</script>

<template>
    <Head title="Backup Database" />

    <AuthenticatedLayout title="Backup Database">
        <div class="p-3">
            <!-- Header Card -->
            <div class="card mb-3">
                <div
                    class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3"
                >
                    <div>
                        <h5 class="mb-1">
                            <i class="fas fa-database text-primary me-2"></i>
                            Backup Database
                        </h5>
                        <p class="text-muted small mb-1">
                            Buat salinan data aplikasi untuk disimpan langsung
                            ke perangkat Anda.
                        </p>
                        <p class="text-muted small mb-0">
                            <i
                                class="fas me-1"
                                :class="
                                    isOwner
                                        ? 'fa-users text-primary'
                                        : 'fa-user'
                                "
                            ></i>
                            {{
                                isOwner
                                    ? "Menampilkan seluruh riwayat backup dari semua pengguna."
                                    : "Menampilkan riwayat backup yang Anda buat."
                            }}
                        </p>
                    </div>

                    <div class="flex-shrink-0">
                        <button
                            type="button"
                            class="btn btn-primary"
                            :disabled="isBackingUp"
                            @click="runBackup"
                        >
                            <span
                                v-if="isBackingUp"
                                class="spinner-border spinner-border-sm me-2"
                                role="status"
                            ></span>
                            <i v-else class="fas fa-download me-2"></i>
                            {{
                                isBackingUp
                                    ? "Sedang Membuat Backup..."
                                    : "Buat Backup & Unduh"
                            }}
                        </button>
                    </div>
                </div>
            </div>

            <!-- Status Alert -->
            <div
                v-if="statusAlert"
                class="alert alert-dismissible fade show"
                :class="`alert-${statusAlert.type}`"
                role="alert"
            >
                {{ statusAlert.message }}
                <button
                    type="button"
                    class="btn-close"
                    @click="statusAlert = null"
                    aria-label="Tutup"
                ></button>
            </div>

            <!-- History Table -->
            <div class="card">
                <div class="card-header bg-white py-3">
                    <h6 class="mb-0">
                        <i class="fas fa-history me-2"></i>
                        Riwayat Backup
                    </h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-3" style="width: 50px">#</th>
                                    <th>Nama File</th>
                                    <th>Dibuat Oleh</th>
                                    <th>Ukuran</th>
                                    <th>Status</th>
                                    <th>Waktu</th>
                                    <th class="pe-3 text-end" style="width: 150px">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-if="backups.data.length === 0">
                                    <td
                                        colspan="7"
                                        class="text-muted py-5 text-center"
                                    >
                                        <div
                                            class="d-flex flex-column align-items-center justify-content-center"
                                        >
                                            <i
                                                class="fas fa-inbox fa-2x mb-2 opacity-50"
                                            ></i>
                                            <span class="fw-medium"
                                                >Belum ada riwayat backup</span
                                            >
                                            <small class="mt-1">
                                                Klik tombol
                                                <strong
                                                    >Buat Backup &amp;
                                                    Unduh</strong
                                                >
                                                untuk membuat salinan data
                                                pertama Anda.
                                            </small>
                                        </div>
                                    </td>
                                </tr>
                                <tr
                                    v-else
                                    v-for="(backup, index) in backups.data"
                                    :key="backup.id"
                                >
                                    <td class="text-muted ps-3">
                                        {{ (backups.from || 1) + index }}
                                    </td>
                                    <td>
                                        <div class="small fw-medium text-break">
                                            {{ backup.file_name }}
                                        </div>
                                        <div
                                            v-if="backup.status === 'failed'"
                                            class="small text-danger mt-1"
                                        >
                                            Backup gagal dibuat. Silakan coba
                                            lagi atau hubungi tim teknis.
                                        </div>
                                    </td>
                                    <td>
                                        <span v-if="backup.creator">{{
                                            backup.creator.name
                                        }}</span>
                                        <span
                                            v-else-if="
                                                backup.backup_type ===
                                                'manual_dev_panel'
                                            "
                                            class="text-muted"
                                        >
                                            Tim Teknis
                                        </span>
                                        <span v-else class="text-muted">-</span>
                                    </td>
                                    <td class="text-nowrap">
                                        {{ backup.formatted_size }}
                                    </td>
                                    <td>
                                        <span
                                            class="badge"
                                            :class="
                                                statusBadge(backup.status).class
                                            "
                                        >
                                            {{
                                                statusBadge(backup.status).label
                                            }}
                                        </span>
                                    </td>
                                    <td class="text-nowrap small">
                                        {{ formatDateTime(backup.created_at) }}
                                    </td>
                                    <td class="pe-3 text-end">
                                        <div
                                            class="btn-group btn-group-sm"
                                            role="group"
                                        >
                                            <a
                                                v-if="backup.gdrive_file_id"
                                                :href="
                                                    route(
                                                        'database-backups.download',
                                                        backup.id,
                                                    )
                                                "
                                                class="btn btn-outline-primary"
                                                title="Unduh Backup"
                                            >
                                                <i class="fas fa-download"></i>
                                            </a>
                                            <a
                                                v-if="backup.gdrive_url"
                                                :href="backup.gdrive_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="btn btn-outline-success"
                                                title="Buka di Cloud"
                                            >
                                                <i
                                                    class="fas fa-external-link-alt"
                                                ></i>
                                            </a>
                                            <button
                                                v-if="isOwner"
                                                type="button"
                                                class="btn btn-outline-danger"
                                                title="Hapus Riwayat"
                                                @click="openDeleteModal(backup)"
                                            >
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Pagination -->
                    <div
                        v-if="backups.last_page > 1"
                        class="d-flex justify-content-between align-items-center border-top px-3 py-3"
                    >
                        <div class="text-muted small">
                            Menampilkan {{ backups.from }} - {{ backups.to }}
                            dari {{ backups.total }} data
                        </div>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li
                                    v-for="(link, idx) in backups.links"
                                    :key="idx"
                                    class="page-item"
                                    :class="{
                                        active: link.active,
                                        disabled: !link.url,
                                    }"
                                >
                                    <Link
                                        v-if="link.url"
                                        class="page-link"
                                        :href="link.url"
                                        preserve-state
                                        v-html="link.label"
                                    />
                                    <span
                                        v-else
                                        class="page-link"
                                        v-html="link.label"
                                    ></span>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal (Owner Only) -->
        <div
            v-if="isOwner && deleteTarget"
            class="modal fade show d-block"
            style="background-color: rgba(0, 0, 0, 0.5); z-index: 9999"
            @click.self="closeDeleteModal"
        >
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">
                            <i class="fas fa-trash text-danger me-2"></i>
                            Hapus Riwayat Backup
                        </h5>
                        <button
                            type="button"
                            class="btn-close"
                            :disabled="isDeleting"
                            @click="closeDeleteModal"
                            aria-label="Tutup"
                        ></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-2">
                            Yakin ingin menghapus catatan backup berikut?
                        </p>
                        <div
                            class="bg-light rounded border p-2 small fw-medium text-break mb-3"
                        >
                            {{ deleteTarget.file_name }}
                        </div>

                        <div
                            v-if="deleteTarget.gdrive_file_id"
                            class="form-check"
                        >
                            <input
                                id="deleteFromDriveCheck"
                                v-model="deleteFromDrive"
                                type="checkbox"
                                class="form-check-input"
                                :disabled="isDeleting"
                            />
                            <label
                                for="deleteFromDriveCheck"
                                class="form-check-label small"
                            >
                                Hapus juga file cadangan di penyimpanan cloud
                                (untuk mengosongkan ruang penyimpanan).
                            </label>
                        </div>
                        <p
                            v-if="
                                deleteTarget.gdrive_file_id && !deleteFromDrive
                            "
                            class="text-muted small mb-0 mt-2"
                        >
                            Jika tidak dicentang, hanya catatan riwayat yang
                            dihapus dan file di penyimpanan cloud tetap aman.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button
                            type="button"
                            class="btn btn-secondary"
                            :disabled="isDeleting"
                            @click="closeDeleteModal"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            class="btn btn-danger"
                            :disabled="isDeleting"
                            @click="submitDelete"
                        >
                            <span
                                v-if="isDeleting"
                                class="spinner-border spinner-border-sm me-2"
                                role="status"
                            ></span>
                            Hapus
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
