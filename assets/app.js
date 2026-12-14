// 小型网页互动，例如菜单、日历和提示。 / Small browser interactions such as menus and notices.
document.addEventListener("DOMContentLoaded", () => {
    // Keep the viewport at the action's location when a POST redirects back to the same page.
    // Explicit hash links and redirects to another page keep their normal navigation behavior.
    const scrollRestoreKey = "stayease-post-scroll";
    const pageKey = (url) => url.searchParams.get("page") || "home";
    let pendingScrollRestore = null;
    try {
        pendingScrollRestore = JSON.parse(
            window.sessionStorage.getItem(scrollRestoreKey) || "null",
        );
        window.sessionStorage.removeItem(scrollRestoreKey);
    } catch (error) {
        pendingScrollRestore = null;
    }
    if (
        pendingScrollRestore &&
        !window.location.hash &&
        pendingScrollRestore.path === window.location.pathname &&
        pendingScrollRestore.page === pageKey(new URL(window.location.href)) &&
        Date.now() - pendingScrollRestore.savedAt < 30000
    ) {
        window.requestAnimationFrame(() =>
            window.requestAnimationFrame(() =>
                window.scrollTo(pendingScrollRestore.x, pendingScrollRestore.y),
            ),
        );
    }
    document.querySelectorAll('form[method="post"]').forEach((form) => {
        form.addEventListener("submit", () => {
            try {
                const currentUrl = new URL(window.location.href);
                window.sessionStorage.setItem(
                    scrollRestoreKey,
                    JSON.stringify({
                        path: currentUrl.pathname,
                        page: pageKey(currentUrl),
                        x: window.scrollX,
                        y: window.scrollY,
                        savedAt: Date.now(),
                    }),
                );
            } catch (error) {
                // Scroll preservation is an enhancement; it should not interrupt a form submission.
            }
        });
    });
    /* 功能目录 / Feature map:
     * - 密码显示、表单验证和停用确认 / Password visibility, validation and status confirmation
     * - 导航、返回、取消预订与退款理由 / Navigation, back links, booking cancellation and refund reasons
     * - 日历、价格预览、照片上传与房源资料联动 / Calendar, price preview, photo upload and listing details
     */
    // Authentication forms can reveal passwords on request. / 登录表单可切换密码显示。
    document.querySelectorAll("[data-password-toggle]").forEach((input) => {
        const wrap = document.createElement("span");
        wrap.className = "password-input-wrap";
        input.parentNode.insertBefore(wrap, input);
        wrap.append(input);
        const toggle = document.createElement("button");
        toggle.type = "button";
        toggle.className = "password-visibility-toggle";
        toggle.innerHTML =
            '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
        toggle.setAttribute("aria-label", "Show password");
        toggle.setAttribute("aria-pressed", "false");
        wrap.append(toggle);
        toggle.addEventListener("click", () => {
            const visible = input.type === "password";
            input.type = visible ? "text" : "password";
            toggle.setAttribute(
                "aria-label",
                visible ? "Hide password" : "Show password",
            );
            toggle.setAttribute("aria-pressed", visible ? "true" : "false");
        });
    });
    document.querySelectorAll("form").forEach((form) => {
        const action = form.querySelector('[name="action"]')?.value;
        if (
            [
                "toggle_customer_status",
                "set_homestay_status",
                "save_homestay",
                "set_promotion_status",
                "set_pricing_rule_status",
            ].includes(action)
        )
            form.addEventListener("submit", (event) => {
                const target = form.querySelector('[name="status"]')?.value;
                const current = form.dataset.currentStatus || "";
                const isDeactivation =
                    target === "Inactive" &&
                    (action === "toggle_customer_status" ||
                        action === "set_promotion_status" ||
                        action === "set_pricing_rule_status" ||
                        current !== "Inactive");
                if (
                    isDeactivation &&
                    !window.confirm(
                        "Deactivate this item? It will no longer be available for normal use.",
                    )
                )
                    event.preventDefault();
            });
    });
    document
        .querySelectorAll("[data-remove-saved-photo]")
        .forEach((input) =>
            input.addEventListener("change", () =>
                input
                    .closest("figure")
                    ?.classList.toggle("marked-for-removal", input.checked),
            ),
        );
    document.querySelectorAll("[data-staged-photo-index]").forEach((button) =>
        button.addEventListener("click", () => {
            const field = button.form?.querySelector(
                "[data-staged-photo-remove-index]",
            );
            if (field) field.value = button.dataset.stagedPhotoIndex || "";
        }),
    );
    // 结束日期不能早于开始日期。 / Keep the end date on or after the start date.
    document.querySelectorAll("[data-range-start]").forEach((startDate) => {
        const endDate = startDate.form.querySelector("[data-range-end]");
        const syncEndDate = () => {
            const validStart = startDate.value && startDate.value >= startDate.min;
            endDate.min = validStart ? startDate.value : startDate.min;
            endDate.dataset.minMessage = validStart
                ? "End date must be on or after the start date."
                : "Please choose a future end date.";
        };

        startDate.addEventListener("input", syncEndDate);
        startDate.addEventListener("change", syncEndDate);
        syncEndDate();
    });
    const pricingRuleForm = document.querySelector("#pricing-rule-form");
    if (pricingRuleForm) {
        const ruleType = pricingRuleForm.elements.namedItem("rule_type");
        const ruleName = pricingRuleForm.elements.namedItem("rule_name");
        const startDate = pricingRuleForm.elements.namedItem("start_date");
        const endDate = pricingRuleForm.elements.namedItem("end_date");
        const nights = pricingRuleForm.elements.namedItem("min_nights");

        // 按规则类型要求填写日期或最低晚数。 / Require dates or a minimum stay according to the rule type.
        const syncPricingRuleFields = () => {
            const seasonal = ruleType.value === "Seasonal";
            const longStay = ruleType.value === "Long Stay";
            const weekend = ruleType.value === "Weekend";
            ruleName.readOnly = weekend;
            if (weekend) ruleName.value = "Weekend Rate (Sat & Sun nights)";
            startDate.required = endDate.required = seasonal;
            startDate.disabled = endDate.disabled = !seasonal;
            nights.required = longStay;
            nights.disabled = !longStay;
            const calendar = pricingRuleForm.querySelector("[data-seasonal-rule-calendar]");
            if (calendar) calendar.hidden = !seasonal;
        };

        ruleType.addEventListener("change", syncPricingRuleFields);
        syncPricingRuleFields();

        const calendar = pricingRuleForm.querySelector("[data-seasonal-rule-calendar]");
        if (calendar) {
            const grid = calendar.querySelector("[data-seasonal-calendar-grid]");
            const title = calendar.querySelector("[data-seasonal-calendar-title]");
            const hint = calendar.querySelector("[data-seasonal-calendar-hint]");
            const unavailableRules = JSON.parse(calendar.dataset.unavailableRules || "[]");
            const minDate = calendar.dataset.minDate;
            const initial = startDate.value || minDate;
            let month = new Date(Number(initial.slice(0, 4)), Number(initial.slice(5, 7)) - 1, 1);
            let selectingEnd = Boolean(startDate.value && !endDate.value);
            const isoDate = (date) => `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}-${String(date.getDate()).padStart(2, "0")}`;
            const isUnavailable = (date) => {
                const home = Number(pricingRuleForm.elements.namedItem("homestay_id").value);
                return unavailableRules.some((rule) => {
                    const ruleHome = Number(rule.homestay_id || 0);
                    const sameScope = home === 0 ? ruleHome === 0 : ruleHome === home;
                    return sameScope && date >= rule.start_date && date <= rule.end_date;
                });
            };
            const renderCalendar = () => {
                const year = month.getFullYear();
                const monthIndex = month.getMonth();
                const firstWeekday = new Date(year, monthIndex, 1).getDay();
                const daysInMonth = new Date(year, monthIndex + 1, 0).getDate();
                title.textContent = month.toLocaleDateString(undefined, { month: "long", year: "numeric" });
                hint.textContent = selectingEnd ? "Select an available end date. Dates crossing another active rule are disabled." : "Select a start date. Grey dates are unavailable for this scope.";
                grid.replaceChildren();
                ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"].forEach((day) => {
                    const label = document.createElement("span");
                    label.className = "seasonal-calendar-weekday";
                    label.textContent = day;
                    grid.append(label);
                });
                for (let blank = 0; blank < firstWeekday; blank++) grid.append(document.createElement("span"));
                for (let number = 1; number <= daysInMonth; number++) {
                    const date = new Date(year, monthIndex, number);
                    const value = isoDate(date);
                    const button = document.createElement("button");
                    button.type = "button";
                    button.className = "seasonal-calendar-day";
                    button.textContent = String(number);
                    const blocked = value < minDate || isUnavailable(value) || (selectingEnd && (value < startDate.value || Array.from({ length: Math.max(0, Math.round((date - new Date(`${startDate.value}T00:00:00`)) / 86400000) + 1) }, (_, offset) => {
                        const day = new Date(`${startDate.value}T00:00:00`);
                        day.setDate(day.getDate() + offset);
                        return isUnavailable(isoDate(day));
                    }).some(Boolean)));
                    button.disabled = blocked;
                    if (blocked) button.classList.add("unavailable");
                    if (value === startDate.value || value === endDate.value) button.classList.add("selected");
                    button.addEventListener("click", () => {
                        if (!selectingEnd) {
                            startDate.value = value;
                            endDate.value = "";
                            selectingEnd = true;
                        } else {
                            endDate.value = value;
                            selectingEnd = false;
                        }
                        startDate.dispatchEvent(new Event("input", { bubbles: true }));
                        startDate.dispatchEvent(new Event("change", { bubbles: true }));
                        endDate.dispatchEvent(new Event("input", { bubbles: true }));
                        endDate.dispatchEvent(new Event("change", { bubbles: true }));
                        renderCalendar();
                    });
                    grid.append(button);
                }
            };
            calendar.querySelector("[data-seasonal-calendar-prev]").addEventListener("click", () => { month.setMonth(month.getMonth() - 1); renderCalendar(); });
            calendar.querySelector("[data-seasonal-calendar-next]").addEventListener("click", () => { month.setMonth(month.getMonth() + 1); renderCalendar(); });
            pricingRuleForm.elements.namedItem("homestay_id").addEventListener("change", renderCalendar);
            startDate.addEventListener("change", () => { selectingEnd = Boolean(startDate.value); renderCalendar(); });
            endDate.addEventListener("change", () => { selectingEnd = false; renderCalendar(); });
            renderCalendar();
        }
    }
    document.querySelectorAll("form").forEach((form) => {
        if (!form.querySelector("[required]")) return;
        form.noValidate = true;
        // 功能：清除单一栏位的错误样式与讯息。输入：表单栏位。输出：无（更新页面显示）。
        // Purpose: Clear one control's validation state. Input: form control. Output: none (updates the page).
        const clearValidation = (control) => {
            control.removeAttribute("aria-invalid");
            control.classList.remove("is-invalid");
            const ratingPicker = control.closest(".review-star-picker");
            if (control.type === "radio" && ratingPicker) {
                const message = ratingPicker.nextElementSibling;
                if (message?.matches("[data-validation-message]")) message.remove();
                return;
            }
            const fieldWrap = control.parentElement?.classList.contains(
                "password-input-wrap",
            )
                ? control.parentElement
                : control;
            fieldWrap.parentElement
                ?.querySelector(":scope > [data-validation-message]")
                ?.remove();
        };
        form.addEventListener(
            "submit",
            (event) => {
                if (
                    form.id === "ai-photo-form" ||
                    [
                        "generate_ai_description",
                        "add_facility",
                        "remove_staged_photo",
                        "remove_homestay_photo",
                    ].includes(event.submitter?.value)
                )
                    return;
                const controls = Array.from(
                    form.querySelectorAll("input,select,textarea"),
                ).filter(
                    (control) => !control.disabled && control.type !== "hidden",
                );
                const invalid = [];
                const invalidRadioGroups = new Set();
                controls.forEach((control) => {
                    if (control.checkValidity()) return;
                    if (control.type === "radio") {
                        const groupName = control.name || control.id;
                        if (invalidRadioGroups.has(groupName)) return;
                        invalidRadioGroups.add(groupName);
                    }
                    invalid.push(control);
                });
                controls.forEach((control) => clearValidation(control));
                if (!invalid.length) return;
                event.preventDefault();
                invalid.forEach((control) => {
                    control.classList.add("is-invalid");
                    control.setAttribute("aria-invalid", "true");
                    const message = document.createElement("small");
                    message.className = "required-field-message";
                    message.dataset.validationMessage = "";
                    message.setAttribute("role", "alert");
                    message.textContent = control.validationMessage;
                    if (control.validity.valueMissing) {
                        message.textContent = control.dataset.requiredMessage || "This field is required.";
                    } else if (control.validity.rangeUnderflow && control.dataset.minMessage) {
                        message.textContent = control.dataset.minMessage;
                    }
                    const ratingPicker = control.type === "radio"
                        ? control.closest(".review-star-picker")
                        : null;
                    if (ratingPicker) {
                        ratingPicker.insertAdjacentElement("afterend", message);
                        return;
                    }
                    const fieldWrap = control.parentElement?.classList.contains(
                        "password-input-wrap",
                    )
                        ? control.parentElement
                        : control;
                    fieldWrap.insertAdjacentElement("afterend", message);
                });
                invalid[0].focus({ preventScroll: false });
            },
            true,
        );
        const clearValidControl = (event) => {
            const control = event.target;
            if (!control.matches("input,select,textarea")) return;
            if (control.type === "radio" && control.name) {
                const radioGroup = controls.filter(
                    (candidate) => candidate.type === "radio" && candidate.name === control.name,
                );
                if (radioGroup.some((candidate) => candidate.checked)) {
                    radioGroup.forEach(clearValidation);
                    return;
                }
            }
            if (
                control.getAttribute("aria-invalid") === "true" &&
                control.checkValidity()
            ) clearValidation(control);
        };
        form.addEventListener("input", clearValidControl);
        form.addEventListener("change", clearValidControl);
    });
    const menu = document.querySelector(".menu-toggle");
    const nav = document.querySelector(".main-nav");
    // 功能：关闭手机导航菜单。输入：无。输出：无（更新页面显示）。
    // Purpose: Close the mobile navigation menu. Input: none. Output: none (updates the page).
    const closeMenu = () => {
        nav?.classList.remove("open");
        menu?.setAttribute("aria-expanded", "false");
    };
    menu?.addEventListener("click", () => {
        const open = nav?.classList.toggle("open") ?? false;
        menu.setAttribute("aria-expanded", String(open));
    });
    nav?.querySelectorAll("a").forEach((link) =>
        link.addEventListener("click", closeMenu),
    );
    document.addEventListener("keydown", (event) => {
        if (event.key === "Escape") closeMenu();
    });
    document.addEventListener("click", (event) => {
        if (
            nav?.classList.contains("open") &&
            !nav.contains(event.target) &&
            !menu?.contains(event.target)
        )
            closeMenu();
    });
    document.querySelectorAll("[data-page-back]").forEach((button) =>
        button.addEventListener("click", () => {
            const fallback = button.dataset.fallback || "?";
            // 返回上一页，像浏览器的返回键一样撤回上一步导航。
            // Go back one history step, like the browser Back button.
            const previous = document.referrer;
            if (previous) {
                try {
                    if (new URL(previous).origin === window.location.origin) {
                        window.history.back();
                        return;
                    }
                } catch (error) {
                    /* Ignore malformed referrers and use the local fallback. */
                }
            }
            location.assign(fallback);
        }),
    );

    // 促销类型改变时同步折扣上限和说明。 / Match the amount limit to the selected discount type.
    document.querySelectorAll(".promotion-form").forEach((form) => {
        const type = form.querySelector("[name=discount_type]");
        const value = form.querySelector("[name=discount_value]");
        const hint = form.querySelector("[data-discount-help]");
        // 功能：依折扣类型更新可填写范围提示。输入：无（读取表单选择）。输出：无（更新提示）。
        // Purpose: Update the allowed-value hint for the selected discount type. Input: none. Output: none (updates the hint).
        const updateDiscountLimit = () => {
            const isPercent = type?.value === "Percent";
            if (value) value.max = isPercent ? "100" : "1000";
            if (hint)
                hint.textContent = isPercent
                    ? "Percentage: 1–100% (e.g. 20)."
                    : "Fixed amount: RM 0.01–RM 1,000 (e.g. 50).";
        };
        type?.addEventListener("change", updateDiscountLimit);
        updateDiscountLimit();
    });

    document.querySelectorAll("[data-cancel-dialog-open]").forEach((button) =>
        button.addEventListener("click", () => {
            const dialog = button
                .closest("form")
                ?.querySelector("[data-cancel-booking-dialog]");
            if (!dialog) return;
            dialog.showModal();
            dialog
                .querySelector('select[name="cancel_reason_option"]')
                ?.focus();
        }),
    );
    document.querySelectorAll(".refund-request-actions").forEach((form) =>
        form.addEventListener("submit", (event) => {
            if (event.submitter?.value !== "Rejected") return;
            const reason = form.querySelector('[name="decision_reason"]');
            if (reason && !reason.value.trim()) {
                event.preventDefault();
                reason.setCustomValidity(
                    "Add a reason before rejecting the refund.",
                );
                reason.reportValidity();
                reason.focus();
            }
        }),
    );
    document.querySelectorAll('.refund-request-actions [name="decision"][value="Approved"]').forEach((button) =>
        button.addEventListener("click", () => {
            button.form?.querySelector('[name="decision_reason"]')?.setCustomValidity("");
        }),
    );
    document
        .querySelectorAll('.refund-request-actions [name="decision_reason"]')
        .forEach((field) =>
            field.addEventListener("input", () => field.setCustomValidity("")),
        );
    document.querySelectorAll("[data-cancel-reason]").forEach((select) => {
        const panel = select.form?.querySelector("[data-cancel-other]");
        const input = panel?.querySelector(
            'textarea[name="cancel_reason_other"]',
        );
        // 功能：切换取消原因选 Other 时的文字栏位。输入：无（读取选择值）。输出：无（更新表单状态）。
        // Purpose: Toggle the custom cancellation-reason field. Input: none. Output: none (updates form state).
        const sync = () => {
            const show = select.value === "Other";
            if (panel) panel.hidden = !show;
            if (input) {
                input.disabled = !show;
                input.required = show;
                if (!show) input.value = "";
            }
        };
        select.addEventListener("change", sync);
        sync();
    });
    document.querySelectorAll("[data-cancel-dialog-close]").forEach((button) =>
        button.addEventListener("click", () => {
            button.closest("dialog")?.close();
        }),
    );
    document.querySelectorAll(".cancel-booking-form").forEach((form) => {
        form.addEventListener("submit", (event) => {
            if (
                !event.defaultPrevented &&
                !window.confirm("Are you sure you want to cancel this booking? This cannot be undone.")
            ) {
                event.preventDefault();
            }
        });
    });

    document.querySelectorAll("[data-payment-method]").forEach((input) =>
        input.addEventListener("change", () => {
            const form = input.closest("form");
            form?.querySelectorAll("[data-payment-fields]").forEach((panel) => {
                const active = panel.dataset.paymentFields === input.value;
                panel.hidden = !active;
                panel
                    .querySelectorAll("input,select,textarea")
                    .forEach((field) => (field.disabled = !active));
            });
            form?.querySelectorAll(".payment-method-option").forEach((label) =>
                label.classList.toggle("is-selected", label.contains(input)),
            );
        }),
    );
    document
        .querySelectorAll("[data-payment-method]:checked")
        .forEach((input) =>
            input.dispatchEvent(new Event("change", { bubbles: true })),
        );

    // 格式化卡号和有效期；这些字段只用于本次提交，不会写入付款资料。
    // Format card inputs for this submission; never save them with payment records.
    document.querySelectorAll("[data-card-number]").forEach((input) =>
        input.addEventListener("input", () => {
            const digits = input.value.replace(/\D/g, "").slice(0, 19);
            input.value = digits.replace(/(.{4})/g, "$1 ").trim();
        }),
    );
    document.querySelectorAll("[data-card-expiry]").forEach((input) =>
        input.addEventListener("input", () => {
            const digits = input.value.replace(/\D/g, "").slice(0, 4);
            input.value =
                digits.length > 2
                    ? digits.slice(0, 2) + "/" + digits.slice(2)
                    : digits;
        }),
    );
    document.querySelectorAll("[data-card-cvv]").forEach((input) =>
        input.addEventListener("input", () => {
            input.value = input.value.replace(/\D/g, "").slice(0, 4);
        }),
    );

    const staffToggle = document.querySelector("[data-staff-sidebar-toggle]");
    if (staffToggle) {
        const collapsed =
            localStorage.getItem("stayeaseStaffMenuCollapsed") === "true";
        document.body.classList.toggle("staff-sidebar-collapsed", collapsed);
        // 功能：同步员工侧栏展开状态和按钮提示。输入：无（读取侧栏状态）。输出：无（更新页面）。
        // Purpose: Sync the staff sidebar state and toggle label. Input: none. Output: none (updates the page).
        const syncStaffToggle = () => {
            const isCollapsed = document.body.classList.contains(
                "staff-sidebar-collapsed",
            );
            staffToggle.setAttribute("aria-expanded", String(!isCollapsed));
            staffToggle.setAttribute(
                "aria-label",
                isCollapsed
                    ? "Expand management menu"
                    : "Collapse management menu",
            );
            staffToggle.title = isCollapsed
                ? "Expand management menu"
                : "Collapse management menu";
            staffToggle.textContent = isCollapsed ? "›" : "‹";
        };
        syncStaffToggle();
        staffToggle.addEventListener("click", () => {
            const isCollapsed = document.body.classList.toggle(
                "staff-sidebar-collapsed",
            );
            localStorage.setItem(
                "stayeaseStaffMenuCollapsed",
                String(isCollapsed),
            );
            syncStaffToggle();
        });
    }

    document.querySelectorAll("[data-account-toggle]").forEach((button) =>
        button.addEventListener("click", (event) => {
            event.stopPropagation();
            const menu = button.closest(".account-menu");
            const open = menu?.classList.toggle("is-open") || false;
            button.setAttribute("aria-expanded", String(open));
        }),
    );
    const galleryDialog = document.querySelector("[data-gallery-dialog]");
    if (galleryDialog) {
        const photos = Array.from(
            document.querySelectorAll("[data-gallery-photo]"),
        );
        const galleryImage = galleryDialog.querySelector(
            "[data-gallery-dialog-image]",
        );
        const galleryCount = galleryDialog.querySelector(
            "[data-gallery-count]",
        );
        let galleryIndex = 0;
        // 功能：显示照片图库中的指定照片。输入：照片索引。输出：无（更新图库）。
        // Purpose: Show one photo in the gallery. Input: photo index. Output: none (updates the gallery).
        const showPhoto = (index) => {
            if (!photos.length) return;
            galleryIndex = (index + photos.length) % photos.length;
            const photo = photos[galleryIndex];
            galleryImage.src = photo.currentSrc || photo.src;
            galleryImage.alt = photo.alt;
            galleryCount.textContent =
                "Photo " + (galleryIndex + 1) + " of " + photos.length;
        };
        photos.forEach((photo) => {
            // 功能：开启图库并显示当前照片。输入：无（读取照片索引）。输出：无（开启对话框）。
            // Purpose: Open the gallery on this photo. Input: none. Output: none (opens the dialog).
            const open = () => {
                showPhoto(Number(photo.dataset.galleryIndex || 0));
                galleryDialog.showModal();
            };
            photo.addEventListener("click", open);
            photo.addEventListener("keydown", (event) => {
                if (event.key === "Enter" || event.key === " ") {
                    event.preventDefault();
                    open();
                }
            });
        });
        galleryDialog
            .querySelector("[data-gallery-close]")
            ?.addEventListener("click", () => galleryDialog.close());
        galleryDialog
            .querySelector("[data-gallery-prev]")
            ?.addEventListener("click", () => showPhoto(galleryIndex - 1));
        galleryDialog
            .querySelector("[data-gallery-next]")
            ?.addEventListener("click", () => showPhoto(galleryIndex + 1));
        galleryDialog.addEventListener("click", (event) => {
            if (event.target === galleryDialog) galleryDialog.close();
        });
    }
    document.addEventListener("click", (event) => {
        document.querySelectorAll(".account-menu.is-open").forEach((menu) => {
            if (!menu.contains(event.target)) {
                menu.classList.remove("is-open");
                menu.querySelector("[data-account-toggle]")?.setAttribute(
                    "aria-expanded",
                    "false",
                );
            }
        });
    });

    // 功能：计算下一日的日期文字。输入：YYYY-MM-DD 日期。输出：下一日日期文字。
    // Purpose: Calculate the following calendar date. Input: YYYY-MM-DD date. Output: next date text.
    const nextDate = (value) => {
        if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return "";
        const [year, month, day] = value.split("-").map(Number);
        const date = new Date(Date.UTC(year, month - 1, day + 1));
        return `${date.getUTCFullYear()}-${String(date.getUTCMonth() + 1).padStart(2, "0")}-${String(date.getUTCDate()).padStart(2, "0")}`;
    };
    document.querySelectorAll("form").forEach((form) => {
        const checkin = form.querySelector('[name="check_in"]');
        const checkout = form.querySelector('[name="check_out"]');
        if (!checkin || !checkout) return;
        // 功能：同步入住和退房日期的最小可选日期。输入：无（读取日期栏位）。输出：无（更新栏位）。
        // Purpose: Keep check-in and check-out minimum dates in sync. Input: none. Output: none (updates controls).
        const updateDates = () => {
            const minimum = nextDate(checkin.value);
            if (minimum) checkout.min = minimum;
            checkout.setCustomValidity(
                checkout.value && minimum && checkout.value < minimum
                    ? "Check-out must be at least one day after check-in."
                    : "",
            );
        };
        checkin.addEventListener("input", updateDates);
        checkin.addEventListener("change", updateDates);
        checkout.addEventListener("input", updateDates);
        checkout.addEventListener("change", updateDates);
        form.addEventListener("submit", (event) => {
            updateDates();
            if (!form.checkValidity()) {
                event.preventDefault();
                form.reportValidity();
            }
        });
        updateDates();
    });

    // A prior availability result must not remain actionable after dates or
    // guest count change; its links still contain the old query parameters.
    const invalidateAvailabilityResult = () => {
        const result = document.querySelector(".availability-result");
        if (result) result.hidden = true;
        document
            .querySelectorAll(
                ".customer-calendar-actions, .booking-request-form, .availability-note:not(.draft-resume-banner)",
            )
            .forEach((actions) => {
                actions.hidden = true;
                actions.style.setProperty("display", "none", "important");
                actions.inert = true;
                actions.querySelectorAll("a").forEach((link) => {
                    link.removeAttribute("href");
                    link.setAttribute("aria-disabled", "true");
                    link.tabIndex = -1;
                });
            });
        const selectionNote = document.querySelector(
            "[data-calendar-selection-note]",
        );
        if (selectionNote)
            selectionNote.textContent =
                "Your selection changed. Check availability again to continue.";
    };

    document
        .querySelectorAll(".calendar-search-form, .customer-stay-search")
        .forEach((form) => {
            form.querySelector('[name="homestay_id"], [name="id"]')?.addEventListener(
                "change",
                invalidateAvailabilityResult,
            );
            const guestInput = form.querySelector('[name="guests"]');
            if (guestInput) {
                const validateGuestCount = () => {
                    const maximum = Number(guestInput.max);
                    guestInput.setCustomValidity(
                        maximum > 0 && Number(guestInput.value) > maximum
                            ? "This homestay accommodates up to " + maximum + " guests."
                            : "",
                    );
                    invalidateAvailabilityResult();
                };
                guestInput.addEventListener("input", validateGuestCount);
                guestInput.addEventListener("change", validateGuestCount);
            }
            form.querySelectorAll('[name="check_in"], [name="check_out"]').forEach(
                (dateInput) =>
                    dateInput.addEventListener(
                        "change",
                        invalidateAvailabilityResult,
                    ),
            );
        });

    document
        .querySelectorAll(".customer-calendar-day[data-calendar-date]")
        .forEach((dayButton) =>
            dayButton.addEventListener("click", () => {
                const form =
                    document.querySelector(".calendar-search-form") ||
                    document.querySelector(".booking-form");
                const checkin = form?.querySelector('[name="check_in"]');
                const checkout = form?.querySelector('[name="check_out"]');
                if (!checkin || !checkout) return;
                const date = dayButton.dataset.calendarDate;
                const isBooked = dayButton.classList.contains("booked");
                const selectionNote = document.querySelector(
                    "[data-calendar-selection-note]",
                );
                if (isBooked) {
                    if (
                        !checkin.value ||
                        checkout.value ||
                        date <= checkin.value
                    ) {
                        if (selectionNote)
                            selectionNote.textContent =
                                "A booked night cannot be your check-in. Choose it only as a check-out date after an available night.";
                        return;
                    }
                    checkout.value = date;
                } else if (
                    !checkin.value ||
                    checkout.value ||
                    date <= checkin.value
                ) {
                    checkin.value = date;
                    checkout.value = "";
                } else checkout.value = date;
                if (selectionNote)
                    selectionNote.textContent = checkout.value
                        ? `Selected stay: ${checkin.value} to ${checkout.value}.`
                        : `Check-out date: choose a date after ${checkin.value}.`;
                const minimum = nextDate(checkin.value);
                if (minimum) checkout.min = minimum;
                document
                    .querySelectorAll(".customer-calendar-day")
                    .forEach((item) =>
                        item.classList.remove(
                            "selected-arrival",
                            "selected-departure",
                        ),
                    );
                document
                    .querySelector(
                        `.customer-calendar-day[data-calendar-date="${checkin.value}"]`,
                    )
                    ?.classList.add("selected-arrival");
                if (checkout.value)
                    document
                        .querySelector(
                            `.customer-calendar-day[data-calendar-date="${checkout.value}"]`,
                        )
                        ?.classList.add("selected-departure");
                invalidateAvailabilityResult();
                const estimate = document.querySelector(
                    "[data-calendar-estimate]",
                );
                const totalOutput = estimate?.querySelector(
                    "[data-calendar-total]",
                );
                const breakdown = estimate?.querySelector(
                    "[data-calendar-breakdown]",
                );
                if (
                    estimate &&
                    totalOutput &&
                    breakdown &&
                    checkin.value &&
                    checkout.value
                ) {
                    const rates = new Map(
                        Array.from(
                            document.querySelectorAll(
                                ".customer-calendar-day[data-nightly-rate]",
                            ),
                        ).map((day) => [
                            day.dataset.calendarDate,
                            Number(day.dataset.nightlyRate),
                        ]),
                    );
                    const start = new Date(`${checkin.value}T00:00:00Z`);
                    const end = new Date(`${checkout.value}T00:00:00Z`);
                    let room = 0;
                    let missing = false;
                    for (
                        let cursor = new Date(start);
                        cursor < end;
                        cursor.setUTCDate(cursor.getUTCDate() + 1)
                    ) {
                        const key = cursor.toISOString().slice(0, 10);
                        if (!rates.has(key)) {
                            missing = true;
                            break;
                        }
                        room += rates.get(key);
                    }
                    const nights = Math.round((end - start) / 86400000);
                    if (missing) {
                        totalOutput.textContent =
                            "Check availability to calculate full total";
                        breakdown.textContent =
                            "Your selected dates span another calendar month.";
                    } else if (nights > 0) {
                        let discount = 0;
                        try {
                            const rules = JSON.parse(
                                estimate.dataset.longStayRules || "[]",
                            );
                            rules.forEach((rule) => {
                                if (nights >= Number(rule.nights))
                                    discount = Math.max(
                                        discount,
                                        (room *
                                            Math.max(
                                                0,
                                                -Number(rule.percent),
                                            )) /
                                            100,
                                    );
                            });
                        } catch {}
                        const total = Math.max(0, room - discount);
                        // 功能：把报价总额格式化成马币文字。输入：金额数字。输出：格式化货币文字。
                        // Purpose: Format the quoted total as MYR. Input: amount. Output: formatted currency text.
                        const format = (value) =>
                            new Intl.NumberFormat("en-MY", {
                                style: "currency",
                                currency: "MYR",
                                maximumFractionDigits: 0,
                            }).format(value);
                        totalOutput.textContent = `${format(total)} for ${nights} night${nights === 1 ? "" : "s"}`;
                        breakdown.textContent = `Room ${format(room)}${discount > 0 ? ` · Long-stay discount −${format(discount)}` : ""}`;
                    }
                }
                if (
                    checkin.value &&
                    checkout.value &&
                    checkout.value > checkin.value
                )
                    form.requestSubmit();
            }),
        );

    document.querySelectorAll("[data-check-availability]").forEach((button) =>
        button.addEventListener("click", () => {
            const form = button.closest(".booking-form");
            if (!form) return;
            const checkin = form.querySelector('[name="check_in"]');
            const checkout = form.querySelector('[name="check_out"]');
            if (
                !checkin?.value ||
                !checkout?.value ||
                checkout.value <= checkin.value
            ) {
                checkout?.setCustomValidity(
                    "Choose a check-out date after check-in.",
                );
                form.reportValidity();
                return;
            }
            checkout.setCustomValidity("");
            const params = new URLSearchParams({
                page: "stay",
                id:
                    button.dataset.propertyId ||
                    form.querySelector('[name="homestay_id"]')?.value ||
                    "",
                check_in: checkin.value,
                check_out: checkout.value,
                guests: form.querySelector('[name="guests"]')?.value || "1",
            });
            const promo = form.querySelector('[name="promo_code"]')?.value;
            if (promo) params.set("promo_code", promo);
            const specialRequests = form.querySelector(
                '[name="special_requests"]',
            )?.value;
            if (specialRequests)
                params.set("special_requests", specialRequests);
            window.location.href =
                "?" + params.toString() + "#availability-calendar";
        }),
    );

    document
        .querySelectorAll("[data-ai-photo-input],[data-homestay-photo-input]")
        .forEach((photoInput) => {
            const form = photoInput.closest("form");
            const preview = form?.querySelector(".ai-photo-preview");
            const dropzone = form?.querySelector(".ai-photo-dropzone");
            // 功能：把档案大小显示成 MB。输入：档案大小（bytes）。输出：格式化文字。
            // Purpose: Format a file size in MB. Input: size in bytes. Output: display text.
            const formatBytes = (bytes) =>
                `${(bytes / 1024 / 1024).toFixed(1)} MB`;
            // 功能：更新照片输入框并重新显示预览。输入：照片档案清单。输出：无（更新表单和预览）。
            // Purpose: Update selected files and redraw previews. Input: file list. Output: none (updates form and preview).
            const setFiles = (files) => {
                const transfer = new DataTransfer();
                files.forEach((file) => transfer.items.add(file));
                photoInput.files = transfer.files;
                render();
            };
            // 功能：显示照片预览及验证错误。输入：是否正在生成 AI 描述。输出：无（更新预览区域）。
            // Purpose: Render photo previews and validation messages. Input: AI-generation state. Output: none (updates preview area).
            const render = (generating = false) => {
                const files = Array.from(photoInput.files || []);
                const total = files.reduce((sum, file) => sum + file.size, 0);
                let error = "";
                if (files.length > 5) error = "Choose up to 5 photos.";
                else if (
                    files.some(
                        (file) =>
                            !["image/jpeg", "image/png", "image/webp"].includes(
                                file.type,
                            ),
                    )
                )
                    error = "Use JPG, PNG or WebP photos only.";
                else if (files.some((file) => file.size > 5 * 1024 * 1024))
                    error = "Each photo must be 5 MB or smaller.";
                else if (total > 25 * 1024 * 1024)
                    error = "The selected photos must total 25 MB or less.";
                else if (
                    photoInput.hasAttribute("data-ai-photo-input") &&
                    files.length < 1
                )
                    error = "Choose 1 to 5 photos.";
                else if (
                    generating &&
                    photoInput.hasAttribute("data-homestay-photo-input") &&
                    files.length < 1 &&
                    Number(photoInput.dataset.pendingCount || 0) < 1 &&
                    Number(photoInput.dataset.savedCount || 0) < 1
                )
                    error =
                        "Choose at least one photo before generating a description.";
                photoInput.setCustomValidity(error);
                if (preview) {
                    preview.replaceChildren();
                    files.forEach((file, index) => {
                        const row = document.createElement("div");
                        row.className = "ai-upload-file";
                        const image = document.createElement("img");
                        image.src = URL.createObjectURL(file);
                        image.alt = `Preview of ${file.name}`;
                        const info = document.createElement("div");
                        info.className = "ai-upload-file-info";
                        const name = document.createElement("strong");
                        name.textContent = file.name;
                        const size = document.createElement("small");
                        size.textContent = formatBytes(file.size);
                        info.append(name, size);
                        const remove = document.createElement("button");
                        remove.type = "button";
                        remove.className = "ai-upload-remove";
                        remove.setAttribute(
                            "aria-label",
                            `Remove ${file.name}`,
                        );
                        remove.textContent = "×";
                        remove.addEventListener("click", () =>
                            setFiles(files.filter((_, i) => i !== index)),
                        );
                        row.append(image, info, remove);
                        preview.append(row);
                    });
                    if (error) {
                        const note = document.createElement("p");
                        note.className = "upload-error";
                        note.textContent = error;
                        preview.append(note);
                    }
                }
                if (dropzone)
                    dropzone.classList.toggle("has-files", files.length > 0);
            };
            // 功能：下载已保存照片并转成新上传照片可用的格式。输入：房源表单资料。输出：可上传的照片档案清单。
            // Purpose: Fetch saved photos and convert them for the AI upload form. Input: listing form data. Output: uploadable files.
            const prepareSavedPhotos = async () => {
                const homestayId =
                    form?.querySelector('[name="homestay_id"]')?.value || "";
                const imageIds = Array.from(
                    form?.querySelectorAll("[data-saved-photo-id]") || [],
                )
                    .map((photo) => photo.dataset.savedPhotoId)
                    .filter(Boolean);
                if (!homestayId || !imageIds.length)
                    throw new Error(
                        "No saved photos were found for this homestay.",
                    );
                const files = [];
                for (const [index, imageId] of imageIds.entries()) {
                    const params = new URLSearchParams({
                        ai_photo_preview: imageId,
                        homestay_id: homestayId,
                    });
                    const response = await fetch(`?${params.toString()}`, {
                        credentials: "same-origin",
                    });
                    if (!response.ok)
                        throw new Error(
                            (await response.text()) ||
                                "A saved photo could not be opened.",
                        );
                    const source = await createImageBitmap(
                        await response.blob(),
                    );
                    const scale = Math.min(
                        1,
                        1280 / Math.max(source.width, source.height),
                    );
                    const canvas = document.createElement("canvas");
                    canvas.width = Math.max(
                        1,
                        Math.round(source.width * scale),
                    );
                    canvas.height = Math.max(
                        1,
                        Math.round(source.height * scale),
                    );
                    const context = canvas.getContext("2d");
                    if (!context) {
                        source.close();
                        throw new Error(
                            "This browser could not prepare a saved photo.",
                        );
                    }
                    context.drawImage(
                        source,
                        0,
                        0,
                        canvas.width,
                        canvas.height,
                    );
                    source.close();
                    const jpeg = await new Promise((resolve) =>
                        canvas.toBlob(resolve, "image/jpeg", 0.86),
                    );
                    if (!jpeg)
                        throw new Error(
                            "This browser could not convert a saved photo.",
                        );
                    files.push(
                        new File(
                            [jpeg],
                            `saved-homestay-photo-${index + 1}.jpg`,
                            { type: "image/jpeg" },
                        ),
                    );
                }
                return files;
            };
            photoInput.addEventListener("change", render);
            if (dropzone) {
                ["dragenter", "dragover"].forEach((type) =>
                    dropzone.addEventListener(type, (event) => {
                        event.preventDefault();
                        dropzone.classList.add("is-dragging");
                    }),
                );
                ["dragleave", "drop"].forEach((type) =>
                    dropzone.addEventListener(type, (event) => {
                        event.preventDefault();
                        dropzone.classList.remove("is-dragging");
                    }),
                );
                dropzone.addEventListener("drop", (event) =>
                    setFiles(Array.from(event.dataTransfer?.files || [])),
                );
            }
            form?.addEventListener("submit", (event) => {
                const submitter = event.submitter;
                const generating =
                    submitter?.value === "generate_ai_description" ||
                    form.id === "ai-photo-form";
                const addingFacility = submitter?.value === "add_facility";
                const removingStagedPhoto =
                    submitter?.value === "remove_staged_photo";
                const removingSavedPhoto =
                    submitter?.value === "remove_homestay_photo";
                render(generating);
                if (form.hasAttribute("data-homestay-editor")) {
                    const actionField = form.querySelector(
                        'input[type="hidden"][name="action"]',
                    );
                    if (actionField)
                        actionField.value = submitter?.value || "save_homestay";
                }
                if (removingSavedPhoto) {
                    const idField = form.querySelector(
                        "[data-photo-remove-id]",
                    );
                    if (idField) {
                        idField.value = submitter.dataset.imageId || "";
                        idField.disabled = false;
                    }
                }
                if (addingFacility || removingStagedPhoto || removingSavedPhoto)
                    return;
                const reuseSavedField = form.querySelector(
                    "[data-ai-reused-saved-photos]",
                );
                if (
                    generating &&
                    photoInput.hasAttribute("data-homestay-photo-input") &&
                    !photoInput.files?.length &&
                    Number(photoInput.dataset.savedCount || 0) > 0 &&
                    reuseSavedField &&
                    !reuseSavedField.value
                ) {
                    event.preventDefault();
                    if (form.dataset.preparingSavedPhotos === "true") return;
                    form.dataset.preparingSavedPhotos = "true";
                    const originalText =
                        submitter?.textContent ||
                        "Generate description & suggestions";
                    const status = form.querySelector(".ai-generator-status");
                    if (status)
                        status.textContent =
                            "Preparing your saved photos for AI…";
                    if (submitter) {
                        submitter.disabled = true;
                        submitter.textContent = "Preparing saved photos…";
                    }
                    prepareSavedPhotos()
                        .then((files) => {
                            setFiles(files);
                            reuseSavedField.value = "1";
                            form.dataset.preparingSavedPhotos = "false";
                            if (status)
                                status.textContent =
                                    "Saved photos are ready. Generating your description…";
                            if (submitter) {
                                submitter.disabled = false;
                                submitter.textContent = originalText;
                            }
                            form.requestSubmit(submitter || undefined);
                        })
                        .catch((error) => {
                            form.dataset.preparingSavedPhotos = "false";
                            if (status)
                                status.textContent =
                                    "Saved photos could not be prepared. " +
                                    (error?.message ||
                                        "Try again or upload JPG, PNG or WebP photos.");
                            if (submitter) {
                                submitter.disabled = false;
                                submitter.textContent = originalText;
                            }
                        });
                    return;
                }
                if (generating && !photoInput.checkValidity()) {
                    event.preventDefault();
                    photoInput.reportValidity();
                    return;
                }
                const descriptionField = form.querySelector(
                    '[name="description"]',
                );
                if (generating && descriptionField)
                    descriptionField.required = false;
                if (generating) {
                    if (submitter) {
                        submitter.disabled = true;
                        submitter.textContent =
                            "Generating description and suggestions…";
                    }
                    return;
                }
                if (!form.checkValidity()) {
                    event.preventDefault();
                    form.reportValidity();
                    if (descriptionField) descriptionField.required = true;
                    return;
                }
                if (generating && submitter) {
                    submitter.disabled = true;
                    submitter.textContent = "Generating draft…";
                }
            });
        });
    const homestayEditor = document.querySelector("[data-homestay-editor]");
    if (homestayEditor) {
        const stateSelect = homestayEditor.querySelector("[data-state-select]");
        const citySelect = homestayEditor.querySelector(
            "[data-location-city-select]",
        );
        const otherCity = homestayEditor.querySelector("[data-city-other]");
        const otherState = homestayEditor.querySelector("[data-state-other]");
        // 功能：依州名选择显示自订州名栏位。输入：无（读取州名栏位）。输出：无（更新页面）。
        // Purpose: Show the custom-state field when needed. Input: none. Output: none (updates the page).
        const syncOtherState = () => {
            if (!stateSelect || !otherState) return;
            const needsCustom = stateSelect.value === "__other";
            otherState.hidden = !needsCustom;
            otherState.required = needsCustom;
        };
        // 功能：更新城市选项和目前选取的城市。输入：是否重置选择。输出：无（更新下拉选单）。
        // Purpose: Update city choices and the current city selection. Input: reset flag. Output: none (updates the select).
        const syncCityOptions = (reset = false) => {
            if (!stateSelect || !citySelect) return;
            const current = citySelect.value;
            const options = Array.from(
                citySelect.querySelectorAll("option[data-state]"),
            );
            options.forEach((option) => {
                option.hidden = option.dataset.state !== stateSelect.value;
            });
            const selected = options.find((option) => option.value === current);
            if (reset && selected?.dataset.state !== stateSelect.value) {
                citySelect.value = "__other";
                if (otherCity) otherCity.value = "";
            }
            const needsCustom = citySelect.value === "__other";
            if (otherCity) {
                otherCity.hidden = !needsCustom;
                otherCity.required = needsCustom;
            }
        };
        stateSelect?.addEventListener("change", () => {
            syncOtherState();
            syncCityOptions(true);
        });
        citySelect?.addEventListener("change", () => syncCityOptions(false));
        syncOtherState();
        syncCityOptions();
        // 功能：读取 AI 摘要中的房源栏位。输入：资料栏位名称。输出：栏位文字或占位符。
        // Purpose: Read one listing field for the AI summary. Input: field name. Output: field text or placeholder.
        const values = (key) =>
            homestayEditor
                .querySelector(`[data-ai-source="${key}"]`)
                ?.value?.trim() || "—";
        // 功能：同步房源详情和设施到 AI 摘要区。输入：无（读取表单）。输出：无（更新摘要）。
        // Purpose: Sync listing details and facilities into the AI summary. Input: none. Output: none (updates the summary).
        const updateAiSummary = () => {
            const selectedCity =
                citySelect?.value === "__other"
                    ? otherCity?.value?.trim() || "—"
                    : citySelect?.value || "—";
            const selectedState =
                stateSelect?.value === "__other"
                    ? otherState?.value?.trim() || "—"
                    : stateSelect?.value || "—";
            const location =
                [selectedCity, selectedState]
                    .filter((value) => value !== "—")
                    .join(", ") || "—";
            const summaries = {
                location,
                capacity: `${values("capacity")} guests`,
                bedrooms: values("bedrooms"),
                bathrooms: values("bathrooms"),
            };
            Object.entries(summaries).forEach(([key, value]) => {
                const target = homestayEditor.querySelector(
                    `[data-ai-summary="${key}"]`,
                );
                if (target) target.textContent = value;
            });
            const facilities = Array.from(
                homestayEditor.querySelectorAll("[data-ai-facility]:checked"),
            )
                .map((input) =>
                    input.parentElement
                        ?.querySelector("span")
                        ?.textContent?.trim(),
                )
                .filter(Boolean);
            const target = homestayEditor.querySelector(
                '[data-ai-summary="facilities"]',
            );
            if (target) {
                target.replaceChildren();
                if (facilities.length)
                    facilities.forEach((label) => {
                        const chip = document.createElement("span");
                        chip.className = "facility-tag";
                        chip.textContent = label;
                        target.append(chip);
                    });
                else {
                    const note = document.createElement("small");
                    note.textContent = "Select verified facilities above.";
                    target.append(note);
                }
            }
        };
        homestayEditor
            .querySelectorAll("[data-ai-source],[data-ai-facility]")
            .forEach((input) =>
                input.addEventListener("input", updateAiSummary),
            );
        homestayEditor
            .querySelectorAll("[data-ai-facility]")
            .forEach((input) =>
                input.addEventListener("change", updateAiSummary),
            );
        updateAiSummary();
    }
    document
        .querySelector("[data-apply-ai-suggestions]")
        ?.addEventListener("click", (event) => {
            const panel = event.currentTarget.closest(".ai-suggestion-review");
            const data = panel?.querySelector("[data-ai-suggestions]");
            const form = event.currentTarget.closest("form");
            if (!data || !form) return;
            let suggestions;
            try {
                suggestions = JSON.parse(data.dataset.aiSuggestions || "{}");
            } catch {
                return;
            }
            const changedFields = [];
            [
                ["bedrooms", "bedrooms"],
                ["bathrooms", "bathrooms"],
                ["capacity", "capacity"],
            ].forEach(([key, name]) => {
                const field = form.querySelector(`[name="${name}"]`);
                const value = suggestions[key];
                if (
                    field &&
                    !field.value &&
                    value !== null &&
                    value !== undefined
                ) {
                    field.value = String(value);
                    changedFields.push(field);
                }
            });
            // 功能：清除文字中的大小写和非英数字，供设施名称比对。输入：文字。输出：标准化文字。
            // Purpose: Normalize text for facility-name matching. Input: text. Output: lowercase alphanumeric text.
            const normalize = (value) =>
                String(value || "")
                    .toLowerCase()
                    .replace(/[^a-z0-9]+/g, "");
            const missingFacilities = [];
            (suggestions.facilities || []).forEach((item) => {
                const key = normalize(item);
                const match = Array.from(
                    form.querySelectorAll("[data-ai-facility]"),
                ).find((input) => {
                    const label =
                        input.dataset.facilityName ||
                        input.parentElement?.querySelector("span")?.textContent;
                    return normalize(label) === key;
                });
                if (match && !match.checked) {
                    match.checked = true;
                    changedFields.push(match);
                } else if (!match && String(item).trim()) {
                    missingFacilities.push(String(item).trim());
                }
            });
            if (missingFacilities.length) {
                form.querySelectorAll("[data-ai-new-facility]").forEach((input) =>
                    input.remove(),
                );
                missingFacilities.forEach((facility) => {
                    const input = document.createElement("input");
                    input.type = "hidden";
                    input.name = "new_facilities[]";
                    input.value = facility;
                    input.dataset.aiNewFacility = "true";
                    form.append(input);
                });
                const addFacilityButton = form.querySelector(
                    'button[name="action"][value="add_facility"]',
                );
                if (addFacilityButton) {
                    addFacilityButton.click();
                    return;
                }
            }
            form.querySelectorAll(
                "[data-ai-source],[data-ai-facility]",
            ).forEach((input) =>
                input.dispatchEvent(
                    new Event(
                        input.matches('[type="checkbox"]') ? "change" : "input",
                        { bubbles: true },
                    ),
                ),
            );
            event.currentTarget.textContent = changedFields.length
                ? "Suggestions added — highlighted fields need your review"
                : "No blank fields were changed. Check the form values above";
            event.currentTarget.disabled = true;
            const highlightedFields = changedFields.map(
                (field) =>
                    field.closest(".mock-field, .facility-check-grid label") ||
                    field,
            );
            const firstChangedField = highlightedFields[0];
            highlightedFields.forEach((field) => {
                field.classList.add("ai-applied-field");
                window.setTimeout(
                    () => field.classList.remove("ai-applied-field"),
                    3500,
                );
            });
            if (firstChangedField) {
                firstChangedField.scrollIntoView({
                    behavior: "smooth",
                    block: "center",
                });
            }
        });
    const description = document.querySelector("#description-text");
    const descriptionCount = document.querySelector("[data-description-count]");
    if (description && descriptionCount) {
        // 功能：更新描述文字的字数。输入：无（读取描述栏位）。输出：无（更新字数提示）。
        // Purpose: Update the description character count. Input: none (reads the field). Output: none (updates the hint).
        const updateCount = () =>
            (descriptionCount.textContent = String(description.value.length));
        description.addEventListener("input", updateCount);
        updateCount();
    }

    const grid = document.querySelector(".edit-grid");
    document
        .querySelectorAll(".edit-controls [data-direction]")
        .forEach((button) =>
            button.addEventListener("click", () => {
                if (!grid || grid.children.length < 2) return;
                const direction = button.dataset.direction;
                grid.classList.add("is-shifting");
                window.setTimeout(() => {
                    if (direction === "previous")
                        grid.append(grid.lastElementChild);
                    else grid.prepend(grid.firstElementChild);
                    grid.classList.remove("is-shifting");
                    grid.setAttribute(
                        "aria-label",
                        `Featured stays carousel, showing ${grid.children.length} stays`,
                    );
                }, 160);
            }),
        );

    const revealItems = document.querySelectorAll(".reveal");
    const reduceMotion = window.matchMedia(
        "(prefers-reduced-motion: reduce)",
    ).matches;
    if (reduceMotion || !("IntersectionObserver" in window)) {
        revealItems.forEach((item) => item.classList.add("is-visible"));
    } else {
        document.body.classList.add("motion-ready");
        const observer = new IntersectionObserver(
            (entries) =>
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add("is-visible");
                        observer.unobserve(entry.target);
                    }
                }),
            { threshold: 0.12, rootMargin: "0px 0px -36px 0px" },
        );
        revealItems.forEach((item) => observer.observe(item));
    }

    const toast = document.querySelector(".toast");
    if (toast) setTimeout(() => toast.remove(), 5200);
});
