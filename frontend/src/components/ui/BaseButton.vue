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
  background: var(--button-primary-background);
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
  outline: 2px solid var(--button-focus-outline);
  outline-offset: 2px;
}

.base-button:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.base-button--outline {
  border: 1px solid var(--button-outline-border);
  background: var(--button-outline-background);
  color: var(--button-outline-color);
}

.base-button--subtle {
  min-height: 34px;
  padding: 0 11px;
  border: 1px solid var(--button-subtle-border);
  border-radius: 9px;
  background: var(--button-subtle-background);
  color: var(--button-subtle-color);
  font-size: 12px;
  font-weight: 700;
  transition: border-color 160ms ease, background-color 160ms ease, color 160ms ease;
}

.base-button--subtle:hover:not(:disabled) {
  border-color: var(--button-subtle-hover-border);
  background: var(--button-subtle-hover-background);
}

.base-button--subtle:focus-visible {
  outline: 3px solid var(--button-subtle-focus-outline);
  outline-offset: 2px;
}

/* GHOST - View and Edit */
.base-button--ghost {
  border: 1px solid transparent;
  background: var(--button-ghost-background);
  color: var(--button-ghost-color);
  transition: border-color 160ms ease,
    background-color 160ms ease,
    color 160ms ease;
}

.base-button--ghost:hover:not(:disabled) {
  border-color: var(--button-ghost-hover-border);
  background: var(--button-ghost-hover-background);
  color: var(--button-ghost-hover-color);
}

/* DANGER - Delete */
.base-button--danger {
  border: 1px solid transparent;
  background: var(--button-danger-background);
  color: var(--button-danger-color);
  transition:
    border-color 160ms ease,
    background-color 160ms ease;
}

.base-button--danger:hover:not(:disabled) {
  border-color: var(--button-danger-hover-border);
  background: var(--button-danger-hover-background);
}

.base-button--green {
  background: var(--button-green-background);
  color: #fff;
}

.base-button--sm {
  padding: 7px 11px;
  font-size: 12px;
}
</style>
