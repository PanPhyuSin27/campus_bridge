<script setup lang="ts">
import { computed, nextTick, ref, useId } from "vue";
import { ChevronDown, Search } from "@lucide/vue";
import BaseButton from "@/components/ui/BaseButton.vue";
import type { MarketplaceListing } from "../types/marketplace";

const props = defineProps<{
  items: MarketplaceListing[];
  selectedId: number | null;
  loading: boolean;
  failed: boolean;
  unavailable: boolean;
}>();
const emit = defineEmits<{ select: [id: number | null]; retry: [] }>();

const id = useId();
const root = ref<HTMLElement>();
const searchInput = ref<HTMLInputElement>();
const open = ref(false);
const search = ref("");
const highlightedId = ref<number | null>(null);
const typeLabels = { sale: "Sale", donation: "Donation", wanted: "Needed" };
const dateFormat = new Intl.DateTimeFormat("en-GB", { dateStyle: "medium", timeZone: "Asia/Yangon" });
const allItems = { id: null, label: "All My Items", detail: "" };

const options = computed(() => {
  const groups = new Map<string, MarketplaceListing[]>();
  for (const item of props.items) {
    const key = item.title.trim().toLowerCase() + "|" + item.listing_type;
    const group = groups.get(key) ?? [];
    group.push(item);
    groups.set(key, group);
  }

  return [...groups.values()].flatMap((group) => {
    const labels = group.map((item) => {
      const date = new Date(item.created_at);
      const detail = group.length > 1
        ? [item.category?.name, item.status, Number.isNaN(date.getTime()) ? "" : dateFormat.format(date)]
          .filter(Boolean).join(" · ")
        : "";
      return { id: item.id, label: item.title + " · " + typeLabels[item.listing_type], detail };
    });
    return labels.map((option, index) => {
      const identical = labels.filter(({ detail }) => detail === option.detail);
      return identical.length > 1
        ? { ...option, detail: [option.detail, `${identical.indexOf(option) + 1} of ${identical.length}`]
          .filter(Boolean).join(" · ") }
        : option;
    });
  });
});

const selected = computed(() => options.value.find((option) => option.id === props.selectedId));
const triggerLabel = computed(() => selected.value?.label
  ?? (props.selectedId === null ? allItems.label : props.unavailable ? "Unavailable item" : "Selected item"));
const filtered = computed(() => {
  const term = search.value.trim().toLowerCase();
  return options.value.filter(({ label, detail }) => (label + " " + detail).toLowerCase().includes(term));
});
const visibleOptions = computed(() => [allItems, ...filtered.value]);

function optionId(item: number | null) {
  return `${id}-option-${item ?? "all"}`;
}

async function toggle() {
  if (open.value) {
    close();
    return;
  }
  search.value = "";
  highlightedId.value = selected.value?.id ?? null;
  open.value = true;
  await nextTick();
  searchInput.value?.focus();
  scrollHighlight();
}

function close(restoreFocus = false) {
  open.value = false;
  if (restoreFocus) root.value?.querySelector("button")?.focus();
}

function choose(item: number | null) {
  emit("select", item);
  close(true);
}

function onFocusOut(event: FocusEvent) {
  if (!(event.relatedTarget instanceof Node) || !root.value?.contains(event.relatedTarget)) close();
}

function scrollHighlight() {
  document.getElementById(optionId(highlightedId.value))?.scrollIntoView({ block: "nearest" });
}

function onSearchKey(event: KeyboardEvent) {
  if (event.isComposing) return;
  if (event.key === "Escape") {
    event.preventDefault();
    close(true);
  } else if (event.key === "Enter") {
    event.preventDefault();
    choose(highlightedId.value);
  } else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
    event.preventDefault();
    const current = visibleOptions.value.findIndex((option) => option.id === highlightedId.value);
    const index = Math.max(0, Math.min(visibleOptions.value.length - 1, current + (event.key === "ArrowDown" ? 1 : -1)));
    highlightedId.value = visibleOptions.value[index]?.id ?? null;
    scrollHighlight();
  }
}
</script>

<template>
  <div ref="root" class="history-item-picker" @focusout="onFocusOut">
    <BaseButton
      variant="outline"
      class="history-item-trigger"
      :aria-expanded="open"
      :aria-controls="open ? id + '-popup' : undefined"
      :aria-label="'My Item: ' + triggerLabel + (selected?.detail ? ' · ' + selected.detail : '')"
      @click="toggle"
      @keydown.down.prevent="!open && toggle()"
    >
      <span class="history-item-label">
        {{ triggerLabel }}
        <small v-if="selected?.detail">{{ selected.detail }}</small>
      </span>
      <ChevronDown :size="16" aria-hidden="true" />
    </BaseButton>

    <div v-if="open" :id="id + '-popup'" class="history-item-popup">
      <label class="history-item-search">
        <Search :size="16" aria-hidden="true" />
        <input
          ref="searchInput"
          v-model="search"
          type="text"
          role="combobox"
          autocomplete="off"
          aria-label="Search my items"
          aria-autocomplete="list"
          aria-expanded="true"
          :aria-controls="id + '-options'"
          :aria-activedescendant="optionId(highlightedId)"
          placeholder="Search my items…"
          @input="highlightedId = filtered[0]?.id ?? null"
          @keydown="onSearchKey"
        />
      </label>
      <ul :id="id + '-options'" class="history-item-options" role="listbox" aria-label="My items">
        <li
          v-for="option in visibleOptions"
          :id="optionId(option.id)"
          :key="option.id ?? 'all'"
          role="option"
          :aria-selected="option.id === selectedId"
          :class="{ highlighted: option.id === highlightedId }"
          @mousedown.prevent
          @click="choose(option.id)"
        >
          {{ option.label }}
          <small v-if="option.detail">{{ option.detail }}</small>
        </li>
      </ul>
      <p v-if="loading" role="status">Loading your items…</p>
      <p v-else-if="failed" role="alert">
        Could not load your items.
        <BaseButton variant="outline" size="sm" @click="emit('retry')">Retry items</BaseButton>
      </p>
      <p v-else-if="!filtered.length && search.trim()" role="status">No items match that search.</p>
    </div>
    <p v-if="unavailable" class="history-item-unavailable" role="status">
      Item unavailable. Choose All My Items or another item.
    </p>
  </div>
</template>

<style scoped>
.history-item-picker {
  position: relative;
  min-width: 0;
}

.history-item-trigger {
  justify-content: space-between;
  width: 100%;
  min-height: 36px;
  padding: 5px 8px;
  border-color: #ded7f2;
  border-radius: 8px;
  color: var(--text);
  font-size: 13px;
  font-weight: 650;
  text-align: start;
  white-space: normal;
}

.history-item-trigger svg { flex: none; }
.history-item-label { min-width: 0; overflow-wrap: anywhere; }

.history-item-popup {
  position: absolute;
  z-index: 3;
  inset: calc(100% + 6px) 0 auto;
  padding: 8px;
  border: 1px solid #ded7f2;
  border-radius: 10px;
  background: #fff;
  box-shadow: var(--shadow);
}

.history-item-search {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 8px;
  border: 1px solid #ded7f2;
  border-radius: 8px;
  color: var(--muted);
}

.history-item-search svg { flex: none; }

.history-item-search:focus-within {
  outline: 2px solid var(--purple);
  outline-offset: 1px;
}

.history-item-search input {
  width: 100%;
  min-width: 0;
  border: 0;
  outline: 0;
  color: var(--text);
  font: inherit;
  font-size: 13px;
}

.history-item-options {
  max-block-size: min(230px, 42vh);
  margin: 6px 0 0;
  padding: 0;
  overflow: auto;
  overscroll-behavior: contain;
  list-style: none;
}

.history-item-options li {
  padding: 8px;
  border-radius: 6px;
  color: var(--text);
  font-size: 13px;
  overflow-wrap: anywhere;
  cursor: pointer;
}

.history-item-options li[aria-selected="true"] { font-weight: 750; color: var(--purple); }
.history-item-options li.highlighted,
.history-item-options li:hover { background: #f2ecff; }

.history-item-picker small {
  display: block;
  margin-top: 2px;
  color: var(--muted);
  font-size: 11px;
}

.history-item-picker p {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 12px;
}
</style>
