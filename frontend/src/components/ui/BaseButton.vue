<script setup lang="ts">
type ButtonVariant = "primary" | "outline" | "ghost" | "danger" | "green" | "subtle";
type ButtonSize = "default" | "sm";
type ButtonType = "button" | "submit" | "reset";

withDefaults(
  defineProps<{
    variant?: ButtonVariant;
    size?: ButtonSize;
    type?: ButtonType;
    disabled?: boolean;
  }>(),
  {
    variant: "primary",
    size: "default",
    type: "button",
    disabled: false,
  },
);
</script>

<template>
  <button
    class="base-button"
    :class="[`base-button--${variant}`, `base-button--${size}`]"
    :type="type"
    :disabled="disabled"
    v-bind="$attrs"
  >
    <slot />
  </button>
</template>

<style scoped>
.base-button {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 10px 15px;
  border: 0;
  border-radius: 10px;
  background: linear-gradient(115deg, #8233f4, #5727ce);
  color: #fff;
  font: inherit;
  font-weight: 750;
  text-decoration: none;
  white-space: nowrap;
  cursor: pointer;
}

.base-button:hover:not(:disabled) {
  filter: brightness(1.07);
}

.base-button:focus-visible {
  outline: 2px solid #6c2dea;
  outline-offset: 2px;
}

.base-button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.base-button--outline {
  border: 1px solid #a68af9;
  background: #fff;
  color: #6427d4;
}

.base-button--subtle {
  min-height: 34px;
  padding: 0 11px;
  border: 1px solid var(--line, #e7e0f5);
  border-radius: 9px;
  background: #fff;
  color: var(--purple, #6c2dea);
  font-size: 12px;
  font-weight: 700;
  transition: border-color 160ms ease, background-color 160ms ease, color 160ms ease;
}

.base-button--subtle:hover:not(:disabled) {
  border-color: #c9b8f3;
  background: #f8f5ff;
}

.base-button--subtle:focus-visible {
  outline: 3px solid #a98af0;
  outline-offset: 2px;
}

/* GHOST - View and Edit */
.base-button--ghost {
  border: 1px solid transparent;
  background: #f2eeff;
  color: #652ece;
  transition: border-color 160ms ease,
    background-color 160ms ease,
    color 160ms ease;
}

.base-button--ghost:hover:not(:disabled) {
  border-color: #a68af9;
  background: #f8f5ff;
  color: #5727ce;
}

/* DANGER - Delete */
.base-button--danger {
  border: 1px solid transparent;
  background: #ffe8ec;
  color: #c92f49;
  transition:
    border-color 160ms ease,
    background-color 160ms ease;
}

.base-button--danger:hover:not(:disabled) {
  border-color: #e98a99;
  background: #ffeded;
}

.base-button--green {
  background: #15966e;
  color: #fff;
}

.base-button--sm {
  padding: 7px 11px;
  font-size: 12px;
}
</style>
