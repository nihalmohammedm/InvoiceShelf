<script setup lang="ts">
import { computed } from 'vue'
import LogoTile from './LogoTile.vue'

/**
 * The lockup: the mark in its tile, then the wordmark.
 *
 * The wordmark is live text in the surrounding font, in the surrounding text
 * colour (a text-heading class, say). `lightColor` still sets it directly for callers
 * that pass one; `darkColor` is kept for compatibility and unused.
 */
interface Props {
  darkColor?: string
  lightColor?: string
}

const props = withDefaults(defineProps<Props>(), {
  darkColor: undefined,
  lightColor: undefined,
})

const style = computed(() => (props.lightColor ? { color: props.lightColor } : undefined))
</script>

<template>
  <svg
    viewBox="0 0 238 48"
    xmlns="http://www.w3.org/2000/svg"
    fill="none"
    :style="style"
    role="img"
    aria-label="Nihals Invoicer"
  >
    <LogoTile />
    <text
      x="60"
      y="33"
      fill="currentColor"
      font-family="inherit"
      font-size="25"
      font-weight="600"
      textLength="172"
      lengthAdjust="spacingAndGlyphs"
    >Nihals Invoicer</text>
  </svg>
</template>
