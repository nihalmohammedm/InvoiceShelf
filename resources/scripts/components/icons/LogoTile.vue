<template>
  <!--
    The mark in its indigo tile, drawn into a 48 x 48 area of the parent
    <svg>: a white "N". Same tile colours as before, so it follows the theme.
  -->
  <defs>
    <linearGradient :id="gradientId" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" style="stop-color: var(--color-hero-to)" />
      <stop offset="1" style="stop-color: var(--color-hero-from)" />
    </linearGradient>
  </defs>
  <rect width="48" height="48" rx="11" :fill="`url(#${gradientId})`" />
  <path
    d="M15 35V13h4.4l9.2 14.4V13H33v22h-4.4l-9.2-14.4V35Z"
    fill="#fff"
  />
</template>

<script setup lang="ts">
import { useId } from 'vue'

// Each logo on the page gets its own gradient, so hiding one never blanks another
const gradientId = `logo-tile-${useId()}`
</script>
