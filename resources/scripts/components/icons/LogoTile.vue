<template>
  <!--
    The mark in its indigo tile, drawn into a 48 x 48 area of the parent
    <svg>: a white "D". Same tile colours as before, so it follows the theme.
  -->
  <defs>
    <linearGradient :id="gradientId" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0" style="stop-color: var(--color-hero-to)" />
      <stop offset="1" style="stop-color: var(--color-hero-from)" />
    </linearGradient>
  </defs>
  <rect width="48" height="48" rx="11" :fill="`url(#${gradientId})`" />
  <path
    d="M15 13h8.6c6.2 0 10.4 4.3 10.4 11s-4.2 11-10.4 11H15Zm4.3 4.2v13.6h4.1c3.6 0 5.9-2.6 5.9-6.8s-2.3-6.8-5.9-6.8Z"
    fill="#fff"
    fill-rule="evenodd"
  />
</template>

<script setup lang="ts">
import { useId } from 'vue'

// Each logo on the page gets its own gradient, so hiding one never blanks another
const gradientId = `logo-tile-${useId()}`
</script>
