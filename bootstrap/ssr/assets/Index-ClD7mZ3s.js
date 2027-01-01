import { ref, unref, withCtx, createVNode, createBlock, createCommentVNode, createTextVNode, toDisplayString, openBlock, Fragment, renderList, withModifiers, withDirectives, vModelCheckbox, useSSRContext } from "vue";
import { ssrRenderComponent, ssrRenderClass, ssrInterpolate, ssrIncludeBooleanAttr, ssrRenderStyle, ssrRenderList, ssrRenderAttr, ssrLooseContain } from "vue/server-renderer";
import { _ as _sfc_main$1 } from "./AuthenticatedLayout-BgPXRqfz.js";
import { Head, Link, router } from "@inertiajs/vue3";
import "./_plugin-vue_export-helper-1tPrXgE0.js";
import "vue3-toastify";
const _sfc_main = {
  __name: "Index",
  __ssrInlineRender: true,
  props: {
    backups: Object,
    isOwner: Boolean
  },
  setup(__props) {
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
            Accept: "application/gzip, application/json"
          },
          credentials: "same-origin"
        });
        if (!response.ok) {
          let message = "Maaf, backup belum berhasil dibuat. Silakan coba lagi beberapa saat lagi.";
          if (response.status === 419) {
            message = "Sesi halaman telah diperbarui. Silakan refresh halaman lalu coba lagi.";
          } else if (response.status === 401) {
            message = "Sesi login Anda telah berakhir. Silakan login kembali.";
          } else if (response.status === 403) {
            message = "Anda tidak memiliki akses untuk menjalankan tindakan ini.";
          }
          statusAlert.value = { type: "danger", message };
          return;
        }
        const backupStatus = response.headers.get("X-Backup-Status") || "completed";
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
            message: `Backup "${filename}" sudah terunduh ke perangkat Anda, namun belum tersimpan ke penyimpanan cloud. Silakan kabari tim teknis jika diperlukan.`
          };
        } else {
          statusAlert.value = {
            type: "success",
            message: `Backup "${filename}" berhasil dibuat dan sudah diunduh ke perangkat Anda.`
          };
        }
        router.reload({ only: ["backups"] });
      } catch {
        statusAlert.value = {
          type: "danger",
          message: "Terjadi kendala saat membuat backup. Pastikan koneksi internet stabil lalu coba lagi."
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
          delete_from_drive: deleteFromDrive.value ? 1 : 0
        },
        preserveScroll: true,
        onFinish: () => {
          isDeleting.value = false;
          deleteTarget.value = null;
          deleteFromDrive.value = false;
        }
      });
    };
    const statusBadge = (status) => {
      const map = {
        completed: { class: "bg-success", label: "Berhasil" },
        gdrive_failed: {
          class: "bg-warning text-dark",
          label: "Tersimpan Lokal"
        },
        failed: { class: "bg-danger", label: "Gagal" },
        processing: { class: "bg-info text-dark", label: "Diproses" }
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
        minute: "2-digit"
      });
    };
    return (_ctx, _push, _parent, _attrs) => {
      _push(`<!--[-->`);
      _push(ssrRenderComponent(unref(Head), { title: "Backup Database" }, null, _parent));
      _push(ssrRenderComponent(_sfc_main$1, { title: "Backup Database" }, {
        default: withCtx((_, _push2, _parent2, _scopeId) => {
          if (_push2) {
            _push2(`<div class="p-3"${_scopeId}><div class="card mb-3"${_scopeId}><div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3"${_scopeId}><div${_scopeId}><h5 class="mb-1"${_scopeId}><i class="fas fa-database text-primary me-2"${_scopeId}></i> Backup Database </h5><p class="text-muted small mb-1"${_scopeId}> Buat salinan data aplikasi untuk disimpan langsung ke perangkat Anda. </p><p class="text-muted small mb-0"${_scopeId}><i class="${ssrRenderClass([
              __props.isOwner ? "fa-users text-primary" : "fa-user",
              "fas me-1"
            ])}"${_scopeId}></i> ${ssrInterpolate(__props.isOwner ? "Menampilkan seluruh riwayat backup dari semua pengguna." : "Menampilkan riwayat backup yang Anda buat.")}</p></div><div class="flex-shrink-0"${_scopeId}><button type="button" class="btn btn-primary"${ssrIncludeBooleanAttr(isBackingUp.value) ? " disabled" : ""}${_scopeId}>`);
            if (isBackingUp.value) {
              _push2(`<span class="spinner-border spinner-border-sm me-2" role="status"${_scopeId}></span>`);
            } else {
              _push2(`<i class="fas fa-download me-2"${_scopeId}></i>`);
            }
            _push2(` ${ssrInterpolate(isBackingUp.value ? "Sedang Membuat Backup..." : "Buat Backup & Unduh")}</button></div></div></div>`);
            if (statusAlert.value) {
              _push2(`<div class="${ssrRenderClass([`alert-${statusAlert.value.type}`, "alert alert-dismissible fade show"])}" role="alert"${_scopeId}>${ssrInterpolate(statusAlert.value.message)} <button type="button" class="btn-close" aria-label="Tutup"${_scopeId}></button></div>`);
            } else {
              _push2(`<!---->`);
            }
            _push2(`<div class="card"${_scopeId}><div class="card-header bg-white py-3"${_scopeId}><h6 class="mb-0"${_scopeId}><i class="fas fa-history me-2"${_scopeId}></i> Riwayat Backup </h6></div><div class="card-body p-0"${_scopeId}><div class="table-responsive"${_scopeId}><table class="table table-hover align-middle mb-0"${_scopeId}><thead class="table-light"${_scopeId}><tr${_scopeId}><th class="ps-3" style="${ssrRenderStyle({ "width": "50px" })}"${_scopeId}>#</th><th${_scopeId}>Nama File</th><th${_scopeId}>Dibuat Oleh</th><th${_scopeId}>Ukuran</th><th${_scopeId}>Status</th><th${_scopeId}>Waktu</th><th class="pe-3 text-end" style="${ssrRenderStyle({ "width": "150px" })}"${_scopeId}> Aksi </th></tr></thead><tbody${_scopeId}>`);
            if (__props.backups.data.length === 0) {
              _push2(`<tr${_scopeId}><td colspan="7" class="text-muted py-5 text-center"${_scopeId}><div class="d-flex flex-column align-items-center justify-content-center"${_scopeId}><i class="fas fa-inbox fa-2x mb-2 opacity-50"${_scopeId}></i><span class="fw-medium"${_scopeId}>Belum ada riwayat backup</span><small class="mt-1"${_scopeId}> Klik tombol <strong${_scopeId}>Buat Backup &amp; Unduh</strong> untuk membuat salinan data pertama Anda. </small></div></td></tr>`);
            } else {
              _push2(`<!--[-->`);
              ssrRenderList(__props.backups.data, (backup, index) => {
                _push2(`<tr${_scopeId}><td class="text-muted ps-3"${_scopeId}>${ssrInterpolate((__props.backups.from || 1) + index)}</td><td${_scopeId}><div class="small fw-medium text-break"${_scopeId}>${ssrInterpolate(backup.file_name)}</div>`);
                if (backup.status === "failed") {
                  _push2(`<div class="small text-danger mt-1"${_scopeId}> Backup gagal dibuat. Silakan coba lagi atau hubungi tim teknis. </div>`);
                } else {
                  _push2(`<!---->`);
                }
                _push2(`</td><td${_scopeId}>`);
                if (backup.creator) {
                  _push2(`<span${_scopeId}>${ssrInterpolate(backup.creator.name)}</span>`);
                } else if (backup.backup_type === "manual_dev_panel") {
                  _push2(`<span class="text-muted"${_scopeId}> Tim Teknis </span>`);
                } else {
                  _push2(`<span class="text-muted"${_scopeId}>-</span>`);
                }
                _push2(`</td><td class="text-nowrap"${_scopeId}>${ssrInterpolate(backup.formatted_size)}</td><td${_scopeId}><span class="${ssrRenderClass([
                  statusBadge(backup.status).class,
                  "badge"
                ])}"${_scopeId}>${ssrInterpolate(statusBadge(backup.status).label)}</span></td><td class="text-nowrap small"${_scopeId}>${ssrInterpolate(formatDateTime(backup.created_at))}</td><td class="pe-3 text-end"${_scopeId}><div class="btn-group btn-group-sm" role="group"${_scopeId}>`);
                if (backup.gdrive_file_id) {
                  _push2(`<a${ssrRenderAttr(
                    "href",
                    _ctx.route(
                      "database-backups.download",
                      backup.id
                    )
                  )} class="btn btn-outline-primary" title="Unduh Backup"${_scopeId}><i class="fas fa-download"${_scopeId}></i></a>`);
                } else {
                  _push2(`<!---->`);
                }
                if (backup.gdrive_url) {
                  _push2(`<a${ssrRenderAttr("href", backup.gdrive_url)} target="_blank" rel="noopener noreferrer" class="btn btn-outline-success" title="Buka di Cloud"${_scopeId}><i class="fas fa-external-link-alt"${_scopeId}></i></a>`);
                } else {
                  _push2(`<!---->`);
                }
                if (__props.isOwner) {
                  _push2(`<button type="button" class="btn btn-outline-danger" title="Hapus Riwayat"${_scopeId}><i class="fas fa-trash"${_scopeId}></i></button>`);
                } else {
                  _push2(`<!---->`);
                }
                _push2(`</div></td></tr>`);
              });
              _push2(`<!--]-->`);
            }
            _push2(`</tbody></table></div>`);
            if (__props.backups.last_page > 1) {
              _push2(`<div class="d-flex justify-content-between align-items-center border-top px-3 py-3"${_scopeId}><div class="text-muted small"${_scopeId}> Menampilkan ${ssrInterpolate(__props.backups.from)} - ${ssrInterpolate(__props.backups.to)} dari ${ssrInterpolate(__props.backups.total)} data </div><nav${_scopeId}><ul class="pagination pagination-sm mb-0"${_scopeId}><!--[-->`);
              ssrRenderList(__props.backups.links, (link, idx) => {
                _push2(`<li class="${ssrRenderClass([{
                  active: link.active,
                  disabled: !link.url
                }, "page-item"])}"${_scopeId}>`);
                if (link.url) {
                  _push2(ssrRenderComponent(unref(Link), {
                    class: "page-link",
                    href: link.url,
                    "preserve-state": ""
                  }, null, _parent2, _scopeId));
                } else {
                  _push2(`<span class="page-link"${_scopeId}>${link.label ?? ""}</span>`);
                }
                _push2(`</li>`);
              });
              _push2(`<!--]--></ul></nav></div>`);
            } else {
              _push2(`<!---->`);
            }
            _push2(`</div></div></div>`);
            if (__props.isOwner && deleteTarget.value) {
              _push2(`<div class="modal fade show d-block" style="${ssrRenderStyle({ "background-color": "rgba(0, 0, 0, 0.5)", "z-index": "9999" })}"${_scopeId}><div class="modal-dialog modal-dialog-centered"${_scopeId}><div class="modal-content"${_scopeId}><div class="modal-header"${_scopeId}><h5 class="modal-title"${_scopeId}><i class="fas fa-trash text-danger me-2"${_scopeId}></i> Hapus Riwayat Backup </h5><button type="button" class="btn-close"${ssrIncludeBooleanAttr(isDeleting.value) ? " disabled" : ""} aria-label="Tutup"${_scopeId}></button></div><div class="modal-body"${_scopeId}><p class="mb-2"${_scopeId}> Yakin ingin menghapus catatan backup berikut? </p><div class="bg-light rounded border p-2 small fw-medium text-break mb-3"${_scopeId}>${ssrInterpolate(deleteTarget.value.file_name)}</div>`);
              if (deleteTarget.value.gdrive_file_id) {
                _push2(`<div class="form-check"${_scopeId}><input id="deleteFromDriveCheck"${ssrIncludeBooleanAttr(Array.isArray(deleteFromDrive.value) ? ssrLooseContain(deleteFromDrive.value, null) : deleteFromDrive.value) ? " checked" : ""} type="checkbox" class="form-check-input"${ssrIncludeBooleanAttr(isDeleting.value) ? " disabled" : ""}${_scopeId}><label for="deleteFromDriveCheck" class="form-check-label small"${_scopeId}> Hapus juga file cadangan di penyimpanan cloud (untuk mengosongkan ruang penyimpanan). </label></div>`);
              } else {
                _push2(`<!---->`);
              }
              if (deleteTarget.value.gdrive_file_id && !deleteFromDrive.value) {
                _push2(`<p class="text-muted small mb-0 mt-2"${_scopeId}> Jika tidak dicentang, hanya catatan riwayat yang dihapus dan file di penyimpanan cloud tetap aman. </p>`);
              } else {
                _push2(`<!---->`);
              }
              _push2(`</div><div class="modal-footer"${_scopeId}><button type="button" class="btn btn-secondary"${ssrIncludeBooleanAttr(isDeleting.value) ? " disabled" : ""}${_scopeId}> Batal </button><button type="button" class="btn btn-danger"${ssrIncludeBooleanAttr(isDeleting.value) ? " disabled" : ""}${_scopeId}>`);
              if (isDeleting.value) {
                _push2(`<span class="spinner-border spinner-border-sm me-2" role="status"${_scopeId}></span>`);
              } else {
                _push2(`<!---->`);
              }
              _push2(` Hapus </button></div></div></div></div>`);
            } else {
              _push2(`<!---->`);
            }
          } else {
            return [
              createVNode("div", { class: "p-3" }, [
                createVNode("div", { class: "card mb-3" }, [
                  createVNode("div", { class: "card-body d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3" }, [
                    createVNode("div", null, [
                      createVNode("h5", { class: "mb-1" }, [
                        createVNode("i", { class: "fas fa-database text-primary me-2" }),
                        createTextVNode(" Backup Database ")
                      ]),
                      createVNode("p", { class: "text-muted small mb-1" }, " Buat salinan data aplikasi untuk disimpan langsung ke perangkat Anda. "),
                      createVNode("p", { class: "text-muted small mb-0" }, [
                        createVNode("i", {
                          class: [
                            "fas me-1",
                            __props.isOwner ? "fa-users text-primary" : "fa-user"
                          ]
                        }, null, 2),
                        createTextVNode(" " + toDisplayString(__props.isOwner ? "Menampilkan seluruh riwayat backup dari semua pengguna." : "Menampilkan riwayat backup yang Anda buat."), 1)
                      ])
                    ]),
                    createVNode("div", { class: "flex-shrink-0" }, [
                      createVNode("button", {
                        type: "button",
                        class: "btn btn-primary",
                        disabled: isBackingUp.value,
                        onClick: runBackup
                      }, [
                        isBackingUp.value ? (openBlock(), createBlock("span", {
                          key: 0,
                          class: "spinner-border spinner-border-sm me-2",
                          role: "status"
                        })) : (openBlock(), createBlock("i", {
                          key: 1,
                          class: "fas fa-download me-2"
                        })),
                        createTextVNode(" " + toDisplayString(isBackingUp.value ? "Sedang Membuat Backup..." : "Buat Backup & Unduh"), 1)
                      ], 8, ["disabled"])
                    ])
                  ])
                ]),
                statusAlert.value ? (openBlock(), createBlock("div", {
                  key: 0,
                  class: ["alert alert-dismissible fade show", `alert-${statusAlert.value.type}`],
                  role: "alert"
                }, [
                  createTextVNode(toDisplayString(statusAlert.value.message) + " ", 1),
                  createVNode("button", {
                    type: "button",
                    class: "btn-close",
                    onClick: ($event) => statusAlert.value = null,
                    "aria-label": "Tutup"
                  }, null, 8, ["onClick"])
                ], 2)) : createCommentVNode("", true),
                createVNode("div", { class: "card" }, [
                  createVNode("div", { class: "card-header bg-white py-3" }, [
                    createVNode("h6", { class: "mb-0" }, [
                      createVNode("i", { class: "fas fa-history me-2" }),
                      createTextVNode(" Riwayat Backup ")
                    ])
                  ]),
                  createVNode("div", { class: "card-body p-0" }, [
                    createVNode("div", { class: "table-responsive" }, [
                      createVNode("table", { class: "table table-hover align-middle mb-0" }, [
                        createVNode("thead", { class: "table-light" }, [
                          createVNode("tr", null, [
                            createVNode("th", {
                              class: "ps-3",
                              style: { "width": "50px" }
                            }, "#"),
                            createVNode("th", null, "Nama File"),
                            createVNode("th", null, "Dibuat Oleh"),
                            createVNode("th", null, "Ukuran"),
                            createVNode("th", null, "Status"),
                            createVNode("th", null, "Waktu"),
                            createVNode("th", {
                              class: "pe-3 text-end",
                              style: { "width": "150px" }
                            }, " Aksi ")
                          ])
                        ]),
                        createVNode("tbody", null, [
                          __props.backups.data.length === 0 ? (openBlock(), createBlock("tr", { key: 0 }, [
                            createVNode("td", {
                              colspan: "7",
                              class: "text-muted py-5 text-center"
                            }, [
                              createVNode("div", { class: "d-flex flex-column align-items-center justify-content-center" }, [
                                createVNode("i", { class: "fas fa-inbox fa-2x mb-2 opacity-50" }),
                                createVNode("span", { class: "fw-medium" }, "Belum ada riwayat backup"),
                                createVNode("small", { class: "mt-1" }, [
                                  createTextVNode(" Klik tombol "),
                                  createVNode("strong", null, "Buat Backup & Unduh"),
                                  createTextVNode(" untuk membuat salinan data pertama Anda. ")
                                ])
                              ])
                            ])
                          ])) : (openBlock(true), createBlock(Fragment, { key: 1 }, renderList(__props.backups.data, (backup, index) => {
                            return openBlock(), createBlock("tr", {
                              key: backup.id
                            }, [
                              createVNode("td", { class: "text-muted ps-3" }, toDisplayString((__props.backups.from || 1) + index), 1),
                              createVNode("td", null, [
                                createVNode("div", { class: "small fw-medium text-break" }, toDisplayString(backup.file_name), 1),
                                backup.status === "failed" ? (openBlock(), createBlock("div", {
                                  key: 0,
                                  class: "small text-danger mt-1"
                                }, " Backup gagal dibuat. Silakan coba lagi atau hubungi tim teknis. ")) : createCommentVNode("", true)
                              ]),
                              createVNode("td", null, [
                                backup.creator ? (openBlock(), createBlock("span", { key: 0 }, toDisplayString(backup.creator.name), 1)) : backup.backup_type === "manual_dev_panel" ? (openBlock(), createBlock("span", {
                                  key: 1,
                                  class: "text-muted"
                                }, " Tim Teknis ")) : (openBlock(), createBlock("span", {
                                  key: 2,
                                  class: "text-muted"
                                }, "-"))
                              ]),
                              createVNode("td", { class: "text-nowrap" }, toDisplayString(backup.formatted_size), 1),
                              createVNode("td", null, [
                                createVNode("span", {
                                  class: [
                                    "badge",
                                    statusBadge(backup.status).class
                                  ]
                                }, toDisplayString(statusBadge(backup.status).label), 3)
                              ]),
                              createVNode("td", { class: "text-nowrap small" }, toDisplayString(formatDateTime(backup.created_at)), 1),
                              createVNode("td", { class: "pe-3 text-end" }, [
                                createVNode("div", {
                                  class: "btn-group btn-group-sm",
                                  role: "group"
                                }, [
                                  backup.gdrive_file_id ? (openBlock(), createBlock("a", {
                                    key: 0,
                                    href: _ctx.route(
                                      "database-backups.download",
                                      backup.id
                                    ),
                                    class: "btn btn-outline-primary",
                                    title: "Unduh Backup"
                                  }, [
                                    createVNode("i", { class: "fas fa-download" })
                                  ], 8, ["href"])) : createCommentVNode("", true),
                                  backup.gdrive_url ? (openBlock(), createBlock("a", {
                                    key: 1,
                                    href: backup.gdrive_url,
                                    target: "_blank",
                                    rel: "noopener noreferrer",
                                    class: "btn btn-outline-success",
                                    title: "Buka di Cloud"
                                  }, [
                                    createVNode("i", { class: "fas fa-external-link-alt" })
                                  ], 8, ["href"])) : createCommentVNode("", true),
                                  __props.isOwner ? (openBlock(), createBlock("button", {
                                    key: 2,
                                    type: "button",
                                    class: "btn btn-outline-danger",
                                    title: "Hapus Riwayat",
                                    onClick: ($event) => openDeleteModal(backup)
                                  }, [
                                    createVNode("i", { class: "fas fa-trash" })
                                  ], 8, ["onClick"])) : createCommentVNode("", true)
                                ])
                              ])
                            ]);
                          }), 128))
                        ])
                      ])
                    ]),
                    __props.backups.last_page > 1 ? (openBlock(), createBlock("div", {
                      key: 0,
                      class: "d-flex justify-content-between align-items-center border-top px-3 py-3"
                    }, [
                      createVNode("div", { class: "text-muted small" }, " Menampilkan " + toDisplayString(__props.backups.from) + " - " + toDisplayString(__props.backups.to) + " dari " + toDisplayString(__props.backups.total) + " data ", 1),
                      createVNode("nav", null, [
                        createVNode("ul", { class: "pagination pagination-sm mb-0" }, [
                          (openBlock(true), createBlock(Fragment, null, renderList(__props.backups.links, (link, idx) => {
                            return openBlock(), createBlock("li", {
                              key: idx,
                              class: ["page-item", {
                                active: link.active,
                                disabled: !link.url
                              }]
                            }, [
                              link.url ? (openBlock(), createBlock(unref(Link), {
                                key: 0,
                                class: "page-link",
                                href: link.url,
                                "preserve-state": "",
                                innerHTML: link.label
                              }, null, 8, ["href", "innerHTML"])) : (openBlock(), createBlock("span", {
                                key: 1,
                                class: "page-link",
                                innerHTML: link.label
                              }, null, 8, ["innerHTML"]))
                            ], 2);
                          }), 128))
                        ])
                      ])
                    ])) : createCommentVNode("", true)
                  ])
                ])
              ]),
              __props.isOwner && deleteTarget.value ? (openBlock(), createBlock("div", {
                key: 0,
                class: "modal fade show d-block",
                style: { "background-color": "rgba(0, 0, 0, 0.5)", "z-index": "9999" },
                onClick: withModifiers(closeDeleteModal, ["self"])
              }, [
                createVNode("div", { class: "modal-dialog modal-dialog-centered" }, [
                  createVNode("div", { class: "modal-content" }, [
                    createVNode("div", { class: "modal-header" }, [
                      createVNode("h5", { class: "modal-title" }, [
                        createVNode("i", { class: "fas fa-trash text-danger me-2" }),
                        createTextVNode(" Hapus Riwayat Backup ")
                      ]),
                      createVNode("button", {
                        type: "button",
                        class: "btn-close",
                        disabled: isDeleting.value,
                        onClick: closeDeleteModal,
                        "aria-label": "Tutup"
                      }, null, 8, ["disabled"])
                    ]),
                    createVNode("div", { class: "modal-body" }, [
                      createVNode("p", { class: "mb-2" }, " Yakin ingin menghapus catatan backup berikut? "),
                      createVNode("div", { class: "bg-light rounded border p-2 small fw-medium text-break mb-3" }, toDisplayString(deleteTarget.value.file_name), 1),
                      deleteTarget.value.gdrive_file_id ? (openBlock(), createBlock("div", {
                        key: 0,
                        class: "form-check"
                      }, [
                        withDirectives(createVNode("input", {
                          id: "deleteFromDriveCheck",
                          "onUpdate:modelValue": ($event) => deleteFromDrive.value = $event,
                          type: "checkbox",
                          class: "form-check-input",
                          disabled: isDeleting.value
                        }, null, 8, ["onUpdate:modelValue", "disabled"]), [
                          [vModelCheckbox, deleteFromDrive.value]
                        ]),
                        createVNode("label", {
                          for: "deleteFromDriveCheck",
                          class: "form-check-label small"
                        }, " Hapus juga file cadangan di penyimpanan cloud (untuk mengosongkan ruang penyimpanan). ")
                      ])) : createCommentVNode("", true),
                      deleteTarget.value.gdrive_file_id && !deleteFromDrive.value ? (openBlock(), createBlock("p", {
                        key: 1,
                        class: "text-muted small mb-0 mt-2"
                      }, " Jika tidak dicentang, hanya catatan riwayat yang dihapus dan file di penyimpanan cloud tetap aman. ")) : createCommentVNode("", true)
                    ]),
                    createVNode("div", { class: "modal-footer" }, [
                      createVNode("button", {
                        type: "button",
                        class: "btn btn-secondary",
                        disabled: isDeleting.value,
                        onClick: closeDeleteModal
                      }, " Batal ", 8, ["disabled"]),
                      createVNode("button", {
                        type: "button",
                        class: "btn btn-danger",
                        disabled: isDeleting.value,
                        onClick: submitDelete
                      }, [
                        isDeleting.value ? (openBlock(), createBlock("span", {
                          key: 0,
                          class: "spinner-border spinner-border-sm me-2",
                          role: "status"
                        })) : createCommentVNode("", true),
                        createTextVNode(" Hapus ")
                      ], 8, ["disabled"])
                    ])
                  ])
                ])
              ])) : createCommentVNode("", true)
            ];
          }
        }),
        _: 1
      }, _parent));
      _push(`<!--]-->`);
    };
  }
};
const _sfc_setup = _sfc_main.setup;
_sfc_main.setup = (props, ctx) => {
  const ssrContext = useSSRContext();
  (ssrContext.modules || (ssrContext.modules = /* @__PURE__ */ new Set())).add("resources/js/Pages/DatabaseBackups/Index.vue");
  return _sfc_setup ? _sfc_setup(props, ctx) : void 0;
};
export {
  _sfc_main as default
};
