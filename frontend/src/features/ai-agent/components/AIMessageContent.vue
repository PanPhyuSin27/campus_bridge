<script setup lang="ts">
import { computed } from 'vue'
import { marked } from 'marked'
import DOMPurify from 'dompurify'

const props = defineProps<{
  content: string
}>()

const safeHtml = computed(() => {
  const html = marked.parse(props.content, {
    async: false,
    gfm: true,
    breaks: false,
  })

  return DOMPurify.sanitize(html, {
    ALLOWED_TAGS: [
      'p', 'br', 'strong', 'em', 'del',
      'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
      'ul', 'ol', 'li', 'blockquote', 'hr',
      'pre', 'code', 'a',
      'table', 'thead', 'tbody', 'tr', 'th', 'td',
    ],
    ALLOWED_ATTR: ['href', 'title', 'class', 'start'],
    ALLOW_DATA_ATTR: false,
  })
})
</script>

<template>
  <div class="ai-markdown" v-html="safeHtml" />
</template>

<style scoped>
.ai-markdown {
  min-width: 0;
  color: #1f2937;
  font-size: 15px;
  line-height: 1.9;
  overflow-wrap: anywhere;
  white-space: normal;
}

.ai-markdown :deep(p) {
  margin: 0 0 14px;
}

.ai-markdown :deep(h1),
.ai-markdown :deep(h2),
.ai-markdown :deep(h3),
.ai-markdown :deep(h4),
.ai-markdown :deep(h5),
.ai-markdown :deep(h6) {
  margin: 20px 0 10px;
  color: #111827;
  font-weight: 700;
  line-height: 1.6;
}

.ai-markdown :deep(h1) {
  font-size: 22px;
}

.ai-markdown :deep(h2) {
  font-size: 19px;
}

.ai-markdown :deep(h3) {
  font-size: 17px;
}

.ai-markdown :deep(strong) {
  color: #111827;
  font-weight: 700;
}

.ai-markdown :deep(ul),
.ai-markdown :deep(ol) {
  margin: 10px 0 16px;
  padding-inline-start: 24px;
}

.ai-markdown :deep(ul) {
  list-style: disc;
}

.ai-markdown :deep(ol) {
  list-style: decimal;
}

.ai-markdown :deep(li) {
  margin-bottom: 6px;
}

.ai-markdown :deep(li > p) {
  margin-bottom: 6px;
}

.ai-markdown :deep(code) {
  padding: 2px 6px;
  color: #6d28d9;
  background: #f3f0ff;
  border-radius: 5px;
  font-family: monospace;
  font-size: 0.9em;
}

.ai-markdown :deep(pre) {
  max-width: 100%;
  margin: 16px 0;
  padding: 18px;
  overflow-x: auto;
  background: #17152b;
  border-radius: 12px;
  white-space: pre;
  overflow-wrap: normal;
}

.ai-markdown :deep(pre code) {
  padding: 0;
  color: #e5e7eb;
  background: transparent;
  white-space: pre;
}

.ai-markdown :deep(blockquote) {
  margin: 14px 0;
  padding: 8px 16px;
  color: #4b5563;
  background: #f9fafb;
  border-left: 3px solid #8b5cf6;
}

.ai-markdown :deep(table) {
  display: block;
  max-width: 100%;
  margin: 16px 0;
  overflow-x: auto;
  border-collapse: collapse;
}

.ai-markdown :deep(th),
.ai-markdown :deep(td) {
  padding: 10px 14px;
  border: 1px solid #e5e7eb;
  text-align: left;
}

.ai-markdown :deep(th) {
  background: #f5f3ff;
  font-weight: 600;
}

.ai-markdown :deep(a) {
  color: #6d28d9;
  text-decoration: underline;
}

.ai-markdown :deep(hr) {
  margin: 20px 0;
  border: 0;
  border-top: 1px solid #e5e7eb;
}

.ai-markdown :deep(> :first-child) {
  margin-top: 0;
}

.ai-markdown :deep(> :last-child) {
  margin-bottom: 0;
}
</style>
