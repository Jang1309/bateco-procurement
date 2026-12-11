<script setup lang="ts">
import { computed, ref, watch } from "vue";
import { useTranslation } from "i18next-vue";
import { readFileAsDataUri } from "~/utils/image";
import { hasSingleFileExtension } from "~/utils/uploadName";

type AvatarSize = "sm" | "md" | "lg";

const props = withDefaults(
  defineProps<{
    previewSrc?: string | null;
    name?: string;
    label?: string;
    description?: string;
    accept?: string;
    disabled?: boolean;
    required?: boolean;
    error?: string;
    avatarSize?: AvatarSize;
    placeholderIcon?: string;
  }>(),
  {
    previewSrc: null,
    name: "image",
    accept: "image/*",
    disabled: false,
    required: false,
    avatarSize: "md",
    placeholderIcon: "i-lucide-user",
  },
);

const emit = defineEmits<{
  clearError: [];
}>();

const modelValue = defineModel<string | null>({ default: null });

const { t } = useTranslation();

const uploadFile = ref<File | null>(null);
const isProcessing = ref(false);
const invalidName = ref(false);

const resolvedLabel = computed(
  () => props.label ?? t("profileImage.chooseFile"),
);
const resolvedDescription = computed(
  () => props.description ?? t("profileImage.hint"),
);
const previewImage = computed(() => props.previewSrc?.trim() || null);

const avatarSizeClass = computed(
  () =>
    ({
      sm: "size-16",
      md: "size-20",
      lg: "size-24",
    })[props.avatarSize],
);

watch(uploadFile, async (file, _, onCleanup) => {
  emit("clearError");
  isProcessing.value = false;

  if (!file) {
    if (!modelValue.value) {
      return;
    }
    modelValue.value = null;
    return;
  }

  invalidName.value = !hasSingleFileExtension(file.name);
  if (invalidName.value) {
    modelValue.value = null;
    uploadFile.value = null;
    return;
  }

  let stale = false;
  onCleanup(() => {
    stale = true;
  });
  isProcessing.value = true;
  try {
    const image = await readFileAsDataUri(file);
    if (!stale) modelValue.value = image;
  } catch {
    if (!stale) {
      modelValue.value = null;
      uploadFile.value = null;
    }
  } finally {
    if (!stale) isProcessing.value = false;
  }
});

watch(modelValue, (value) => {
  if (!value) {
    uploadFile.value = null;
  }
});
</script>

<template>
  <UFormField
    :name="name"
    :label="resolvedLabel"
    :description="resolvedDescription"
    :required="required"
    :error="invalidName ? t('uploads.invalidName') : error"
  >
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
      <div
        class="relative mx-auto flex shrink-0 items-center justify-center overflow-hidden rounded-lg border border-default bg-elevated sm:mx-0"
        :class="avatarSizeClass"
      >
        <UColorModeImage
          v-if="previewImage"
          :light="previewImage"
          :dark="previewImage"
          :alt="t('profileImage.avatarAlt')"
          class="size-full object-cover"
        />
        <div
          v-else
          class="flex flex-col items-center justify-center gap-1 px-1 text-center text-dimmed"
        >
          <UIcon :name="placeholderIcon" class="size-5 shrink-0" />
          <span class="text-[10px] leading-tight">{{
            t("profileImage.noImage")
          }}</span>
        </div>
      </div>
      <UFileUpload
        v-model="uploadFile"
        :accept="accept"
        :disabled="disabled || isProcessing"
        class="w-full min-h-0 flex-1"
      />
    </div>
  </UFormField>
</template>
