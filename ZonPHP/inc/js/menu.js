(function () {
    "use strict";

    var CLOSE_DELAY_MS = 220;

    function initMenus() {
        var dropdowns = Array.prototype.slice.call(
            document.querySelectorAll(".zp-navbar .zp-nav-dropdown")
        );
        if (!dropdowns.length) {
            return;
        }

        var supportsHover = window.matchMedia &&
            window.matchMedia("(hover: hover) and (pointer: fine)").matches;

        var stateMap = new WeakMap();

        function getState(dd) {
            var state = stateMap.get(dd);
            if (!state) {
                state = { pinned: false, timer: null };
                stateMap.set(dd, state);
            }
            return state;
        }

        function clearTimer(dd) {
            var state = getState(dd);
            if (state.timer !== null) {
                clearTimeout(state.timer);
                state.timer = null;
            }
        }

        function getTrigger(dd) {
            return dd.querySelector(".zp-menu-trigger");
        }

        function getMenu(dd) {
            return dd.querySelector(".zp-dropdown-menu");
        }

        function getItems(dd) {
            var menu = getMenu(dd);
            if (!menu) {
                return [];
            }
            return Array.prototype.slice.call(
                menu.querySelectorAll(".dropdown-item:not(.disabled)")
            );
        }

        function closeDropdown(dd, restoreFocus) {
            clearTimer(dd);
            var state = getState(dd);
            state.pinned = false;
            if (!dd.classList.contains("is-open")) {
                return;
            }
            dd.classList.remove("is-open");
            var trigger = getTrigger(dd);
            if (trigger) {
                trigger.setAttribute("aria-expanded", "false");
                if (restoreFocus) {
                    trigger.focus();
                }
            }
        }

        function closeAll(except) {
            dropdowns.forEach(function (dd) {
                if (dd !== except) {
                    closeDropdown(dd, false);
                }
            });
        }

        function openDropdown(dd, pin) {
            clearTimer(dd);
            closeAll(dd);
            var state = getState(dd);
            if (pin) {
                state.pinned = true;
            }
            dd.classList.add("is-open");
            var trigger = getTrigger(dd);
            if (trigger) {
                trigger.setAttribute("aria-expanded", "true");
            }
        }

        function scheduleClose(dd) {
            clearTimer(dd);
            var state = getState(dd);
            if (state.pinned) {
                return;
            }
            state.timer = setTimeout(function () {
                closeDropdown(dd, false);
            }, CLOSE_DELAY_MS);
        }

        function focusPreferredItem(dd, preferLast) {
            var items = getItems(dd);
            if (!items.length) {
                return;
            }
            if (preferLast) {
                items[items.length - 1].focus();
                return;
            }
            var activeItem = dd.querySelector(".zp-dropdown-menu .dropdown-item.active");
            (activeItem || items[0]).focus();
        }

        dropdowns.forEach(function (dd) {
            var trigger = getTrigger(dd);
            var menu = getMenu(dd);
            if (!trigger || !menu) {
                return;
            }

            if (supportsHover) {
                dd.addEventListener("pointerenter", function (e) {
                    if (e.pointerType !== "mouse") {
                        return;
                    }
                    openDropdown(dd, false);
                });

                dd.addEventListener("pointerleave", function (e) {
                    if (e.pointerType !== "mouse") {
                        return;
                    }
                    scheduleClose(dd);
                });
            }

            trigger.addEventListener("click", function (e) {
                e.preventDefault();
                e.stopPropagation();
                var state = getState(dd);
                if (!dd.classList.contains("is-open")) {
                    openDropdown(dd, true);
                } else if (!state.pinned) {
                    // Hover opened it right before click: pin it open instead of snapping shut
                    clearTimer(dd);
                    state.pinned = true;
                } else {
                    closeDropdown(dd, false);
                }
            });

            trigger.addEventListener("keydown", function (e) {
                if (e.key === "ArrowDown" || e.key === "Enter" || e.key === " ") {
                    e.preventDefault();
                    openDropdown(dd, true);
                    focusPreferredItem(dd, false);
                } else if (e.key === "ArrowUp") {
                    e.preventDefault();
                    openDropdown(dd, true);
                    focusPreferredItem(dd, true);
                } else if (e.key === "Escape") {
                    e.preventDefault();
                    closeDropdown(dd, true);
                }
            });

            menu.addEventListener("keydown", function (e) {
                var items = getItems(dd);
                if (!items.length) {
                    return;
                }
                var idx = items.indexOf(document.activeElement);
                if (e.key === "ArrowDown") {
                    e.preventDefault();
                    items[(idx + 1) % items.length].focus();
                } else if (e.key === "ArrowUp") {
                    e.preventDefault();
                    items[(idx - 1 + items.length) % items.length].focus();
                } else if (e.key === "Home") {
                    e.preventDefault();
                    items[0].focus();
                } else if (e.key === "End") {
                    e.preventDefault();
                    items[items.length - 1].focus();
                } else if (e.key === "Escape") {
                    e.preventDefault();
                    closeDropdown(dd, true);
                }
            });

            menu.addEventListener("click", function (e) {
                var item = e.target.closest(".dropdown-item");
                if (item) {
                    closeDropdown(dd, false);
                }
            });

            dd.addEventListener("focusout", function (e) {
                if (!dd.contains(e.relatedTarget)) {
                    closeDropdown(dd, false);
                }
            });
        });

        document.addEventListener("click", function (e) {
            if (!e.target.closest(".zp-navbar .zp-nav-dropdown")) {
                closeAll(null);
            }
        });

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") {
                dropdowns.forEach(function (dd) {
                    if (dd.classList.contains("is-open")) {
                        closeDropdown(dd, true);
                    }
                });
            }
        });
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initMenus);
    } else {
        initMenus();
    }
})();
