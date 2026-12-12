<script setup>
import { useData } from 'vitepress'
const { lang } = useData()
</script>

<template>
  <figure class="example">
    <figcaption>{{ lang === 'en' ? 'Sample submission · three reviews' : 'Trabalho de exemplo · três revisões' }}</figcaption>
    <div class="peer" v-for="[name, grade] in [['Bruno',16],['Carla',17],['Diogo',5]]" :key="name">
      <span>{{ name }}</span>
      <span class="meter" aria-hidden="true"><i :style="{ width: grade * 5 + '%' }"/></span>
      <b>{{ grade }} / 20</b>
    </div>
    <div class="example-sum">
      <span>{{ lang === 'en' ? 'Equal weights' : 'Pesos iguais' }}</span>
      <b>(16 + 17 + 5) ÷ 3 ≈ {{ lang === 'en' ? '12.67' : '12,67' }}</b>
    </div>
  </figure>
</template>
