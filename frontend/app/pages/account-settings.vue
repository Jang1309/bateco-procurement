<script setup lang="ts">
import * as z from "zod";
import type { FormSubmitEvent, TabsItem } from "@nuxt/ui";
import { renderSVG } from "uqr";
import { useTranslation } from "i18next-vue";
import type { AuthSession } from "~/composables/useAuth";
import { formatDateTime } from "~/composables/useFormat";
import { getApiErrorDisplay, getApiFieldErrors } from "~/utils/response";

// layout: false + <NuxtLayout :name> — supplier dùng layout riêng, quyết định theo user sau middleware auth.
definePageMeta({ layout: false, middleware: "auth" });

type FormRef = {
  setErrors: (errors: Array<{ name: string; message: string }>) => void;
} | null;

const auth = useAuth();
const toast = useToast();
const { t } = useTranslation();

const user = computed(() => auth.user.value);
const layoutName = computed(() =>
  user.value?.type === "supplier" ? "supplier" : "default",
);
const dash = computed(() => t("accountSettings.profile.dash"));

const tabs = computed<TabsItem[]>(() => [
  {
    label: t("accountSettings.tabProfile"),
    icon: "i-lucide-user-round",
    slot: "profile" as const,
    value: "profile",
  },
  {
    label: t("accountSettings.tabSecurity"),
    icon: "i-lucide-shield-check",
    slot: "security" as const,
    value: "security",
  },
]);

function notifyError(error: unknown) {
  toast.add({
    title: getApiErrorDisplay(error),
    color: "error",
    icon: "i-lucide-circle-alert",
  });
}

function notifySuccess(title: string) {
  toast.add({ title, color: "success", icon: "i-lucide-circle-check" });
}

/* ── Profile ─────────────────────────────────────────────── */
const accountTypeLabel = computed(() => {
  const type = user.value?.type;
  if (type === "internal") return t("accountSettings.profile.typeInternal");
  if (type === "supplier") return t("accountSettings.profile.typeSupplier");
  return t("accountSettings.profile.typeOther");
});

const accountFacts = computed(() => [
  {
    label: t("accountSettings.profile.username"),
    value: user.value?.username,
    mono: true,
  },
  { label: t("accountSettings.profile.email"), value: user.value?.email },
  {
    label: t("accountSettings.profile.department"),
    value: user.value?.dept_name,
  },
  {
    label: t("accountSettings.profile.jobPosition"),
    value: user.value?.job_position_name,
  },
  {
    label: t("accountSettings.profile.accountType"),
    value: accountTypeLabel.value,
  },
  {
    label: t("accountSettings.profile.lastLogin"),
    value: formatDateTime(user.value?.last_login_at),
  },
]);

const profileSchema = computed(() =>
  z.object({
    name: z
      .string()
      .trim()
      .min(1, t("accountSettings.profile.fullNameRequired")),
    tel: z.string().optional(),
    address: z.string().optional(),
  }),
);
type ProfileSchema = z.output<typeof profileSchema.value>;

const profileState = reactive({ name: "", tel: "", address: "" });
const profileFormRef = ref<FormRef>(null);
const profileSaving = ref(false);

function resetProfileState() {
  profileState.name = user.value?.name ?? "";
  profileState.tel = user.value?.tel ?? "";
  profileState.address = user.value?.address ?? "";
}
watch(user, resetProfileState, { immediate: true });

const profileDirty = computed(
  () =>
    profileState.name !== (user.value?.name ?? "") ||
    profileState.tel !== (user.value?.tel ?? "") ||
    profileState.address !== (user.value?.address ?? ""),
);

async function onProfileSubmit(event: FormSubmitEvent<ProfileSchema>) {
  profileSaving.value = true;
  profileFormRef.value?.setErrors([]);
  try {
    const res = await auth.updateProfile({
      name: event.data.name.trim(),
      tel: event.data.tel?.trim() || null,
      address: event.data.address?.trim() || null,
    });
    notifySuccess(res.message || t("accountSettings.profile.saved"));
  } catch (error) {
    const fieldErrors = getApiFieldErrors(error);
    if (fieldErrors.length) profileFormRef.value?.setErrors(fieldErrors);
    else notifyError(error);
  } finally {
    profileSaving.value = false;
  }
}

/* ── Password ────────────────────────────────────────────── */
const passwordSchema = computed(() =>
  z
    .object({
      current_password: z
        .string()
        .min(1, t("accountSettings.security.password.currentRequired")),
      new_password: z.string().min(8, t("auth.passwordMinChars")),
      new_password_confirmation: z
        .string()
        .min(1, t("auth.confirmPasswordRequired")),
    })
    .refine((data) => data.new_password === data.new_password_confirmation, {
      message: t("auth.passwordConfirmMismatch"),
      path: ["new_password_confirmation"],
    }),
);
type PasswordSchema = z.output<typeof passwordSchema.value>;

const passwordState = reactive({
  current_password: "",
  new_password: "",
  new_password_confirmation: "",
});
const passwordFormRef = ref<FormRef>(null);
const passwordSaving = ref(false);
const showPasswords = ref(false);

async function onPasswordSubmit(event: FormSubmitEvent<PasswordSchema>) {
  passwordSaving.value = true;
  passwordFormRef.value?.setErrors([]);
  try {
    const res = await auth.changePassword(event.data);
    Object.assign(passwordState, {
      current_password: "",
      new_password: "",
      new_password_confirmation: "",
    });
    notifySuccess(res.message || t("accountSettings.security.password.saved"));
  } catch (error) {
    const fieldErrors = getApiFieldErrors(error);
    if (fieldErrors.length) passwordFormRef.value?.setErrors(fieldErrors);
    else notifyError(error);
  } finally {
    passwordSaving.value = false;
  }
}

/* ── Two-factor ──────────────────────────────────────────── */
const twoFactorEnabled = computed(() =>
  Boolean(user.value?.is_two_factor_enabled),
);
const twoFactorSetup = ref<{ secret: string; otpauthUrl: string } | null>(null);
const twoFactorDisabling = ref(false);
const twoFactorBusy = ref(false);
const twoFactorCode = ref("");
const twoFactorPassword = ref("");
const twoFactorError = ref("");
const secretCopied = ref(false);

// QR tạo ngay trên trình duyệt — không gửi secret ra dịch vụ ngoài.
const twoFactorQrSvg = computed(() =>
  twoFactorSetup.value?.otpauthUrl
    ? renderSVG(twoFactorSetup.value.otpauthUrl, { border: 2 })
    : "",
);

const SIX_DIGITS = /^\d{6}$/;

function resetTwoFactorForm() {
  twoFactorSetup.value = null;
  twoFactorDisabling.value = false;
  twoFactorCode.value = "";
  twoFactorPassword.value = "";
  twoFactorError.value = "";
  secretCopied.value = false;
}

async function startTwoFactorSetup() {
  twoFactorBusy.value = true;
  try {
    const setup = await auth.setupTwoFactor();
    if (!setup.otpauthUrl && !setup.secret) {
      toast.add({
        title: t("accountSettings.security.twoFactor.setupFailed"),
        color: "error",
        icon: "i-lucide-circle-alert",
      });
      return;
    }
    resetTwoFactorForm();
    twoFactorSetup.value = setup;
  } catch (error) {
    notifyError(error);
  } finally {
    twoFactorBusy.value = false;
  }
}

async function confirmTwoFactorSetup() {
  const code = twoFactorCode.value.trim();
  if (!SIX_DIGITS.test(code)) {
    twoFactorError.value = t("accountSettings.security.twoFactor.codeInvalid");
    return;
  }
  twoFactorBusy.value = true;
  twoFactorError.value = "";
  try {
    await auth.confirmTwoFactor(code);
    resetTwoFactorForm();
    notifySuccess(t("accountSettings.security.twoFactor.enabledToast"));
  } catch (error) {
    twoFactorError.value = getApiErrorDisplay(error);
  } finally {
    twoFactorBusy.value = false;
  }
}

async function submitTwoFactorDisable() {
  const code = twoFactorCode.value.trim();
  if (!twoFactorPassword.value) {
    twoFactorError.value = t("auth.passwordRequired");
    return;
  }
  if (!SIX_DIGITS.test(code)) {
    twoFactorError.value = t("accountSettings.security.twoFactor.codeInvalid");
    return;
  }
  twoFactorBusy.value = true;
  twoFactorError.value = "";
  try {
    await auth.disableTwoFactor(twoFactorPassword.value, code);
    resetTwoFactorForm();
    notifySuccess(t("accountSettings.security.twoFactor.disabledToast"));
  } catch (error) {
    twoFactorError.value = getApiErrorDisplay(error);
  } finally {
    twoFactorBusy.value = false;
  }
}

async function copySecret() {
  if (!twoFactorSetup.value?.secret) return;
  try {
    await navigator.clipboard.writeText(twoFactorSetup.value.secret);
    secretCopied.value = true;
    setTimeout(() => {
      secretCopied.value = false;
    }, 2000);
  } catch {
    // Clipboard bị chặn (HTTP không an toàn) — người dùng vẫn chọn và copy tay được.
  }
}

/* ── Sessions ────────────────────────────────────────────── */
const sessions = ref<AuthSession[]>([]);
const sessionsLoading = ref(false);
const sessionsError = ref("");
const revokingSessionId = ref<number | null>(null);
const revokeAllOpen = ref(false);
const revokingAll = ref(false);

async function loadSessions() {
  sessionsLoading.value = true;
  sessionsError.value = "";
  try {
    sessions.value = await auth.fetchSessions();
  } catch (error) {
    sessionsError.value = getApiErrorDisplay(error);
  } finally {
    sessionsLoading.value = false;
  }
}

async function revokeSession(id: number) {
  revokingSessionId.value = id;
  try {
    await auth.destroySession(id);
    sessions.value = sessions.value.filter((session) => session.id !== id);
    notifySuccess(t("accountSettings.security.sessions.revoked"));
  } catch (error) {
    notifyError(error);
  } finally {
    revokingSessionId.value = null;
  }
}

async function revokeAllSessions() {
  revokingAll.value = true;
  await auth.logoutAll();
  // logoutAll đã thu hồi mọi token — dọn phiên gateway và về màn đăng nhập.
  await auth.logoutToLogin();
}

function sessionIcon(label?: string | null) {
  return /mobile|android|iphone|ipad/i.test(label ?? "")
    ? "i-lucide-smartphone"
    : "i-lucide-monitor";
}

onMounted(loadSessions);
</script>

<template>
  <NuxtLayout :name="layoutName">
    <div class="mx-auto flex w-full max-w-5xl flex-col gap-6 pb-8">
      <div>
        <h1 class="text-xl font-semibold text-highlighted">
          {{ t("accountSettings.pageTitle") }}
        </h1>
        <p class="mt-1 text-sm text-muted">
          {{ t("accountSettings.pageSubtitle") }}
        </p>
      </div>

      <UTabs
        :items="tabs"
        default-value="profile"
        variant="link"
        class="w-full"
        :ui="{ content: 'pt-6' }"
      >
        <template #profile>
          <div class="flex flex-col gap-6">
            <UCard>
              <div class="flex flex-wrap items-center gap-4">
                <UAvatar :alt="user?.name || user?.username" size="3xl" />
                <div class="min-w-0 flex-1">
                  <p class="truncate text-lg font-semibold text-highlighted">
                    {{ user?.name || user?.username }}
                  </p>
                  <p class="truncate text-sm text-muted">
                    {{
                      [user?.job_position_name, user?.dept_name]
                        .filter(Boolean)
                        .join(" · ") ||
                      user?.email ||
                      dash
                    }}
                  </p>
                </div>
                <UBadge color="neutral" variant="subtle">
                  {{ accountTypeLabel }}
                </UBadge>
              </div>

              <dl
                class="mt-6 grid gap-x-6 gap-y-5 border-t border-default pt-6 sm:grid-cols-2 lg:grid-cols-3"
              >
                <div
                  v-for="fact in accountFacts"
                  :key="fact.label"
                  class="min-w-0"
                >
                  <dt class="text-xs text-muted">
                    {{ fact.label }}
                  </dt>
                  <dd
                    class="mt-1 truncate text-sm font-medium text-highlighted"
                    :class="{ 'font-mono': fact.mono }"
                  >
                    {{ fact.value || dash }}
                  </dd>
                </div>
              </dl>
            </UCard>

            <UCard>
              <template #header>
                <p class="font-semibold text-highlighted">
                  {{ t("accountSettings.profile.editTitle") }}
                </p>
                <p class="mt-0.5 text-sm text-muted">
                  {{ t("accountSettings.profile.editSubtitle") }}
                </p>
              </template>

              <UForm
                ref="profileFormRef"
                :schema="profileSchema"
                :state="profileState"
                class="grid gap-4 sm:grid-cols-2"
                @submit="onProfileSubmit"
              >
                <UFormField
                  name="name"
                  :label="t('accountSettings.profile.fullName')"
                  required
                >
                  <UInput
                    v-model="profileState.name"
                    class="w-full"
                    autocomplete="name"
                  />
                </UFormField>
                <UFormField
                  name="tel"
                  :label="t('accountSettings.profile.phone')"
                >
                  <UInput
                    v-model="profileState.tel"
                    type="tel"
                    class="w-full"
                    autocomplete="tel"
                  />
                </UFormField>
                <UFormField
                  name="address"
                  :label="t('accountSettings.profile.address')"
                  class="sm:col-span-2"
                >
                  <UTextarea
                    v-model="profileState.address"
                    :rows="2"
                    autoresize
                    class="w-full"
                    autocomplete="street-address"
                  />
                </UFormField>
                <div class="flex justify-end gap-2 sm:col-span-2">
                  <UButton
                    :label="t('common.cancel')"
                    color="neutral"
                    variant="outline"
                    :disabled="!profileDirty || profileSaving"
                    @click="resetProfileState"
                  />
                  <UButton
                    type="submit"
                    :label="t('common.save')"
                    icon="i-lucide-save"
                    :loading="profileSaving"
                    :disabled="!profileDirty"
                  />
                </div>
              </UForm>
            </UCard>
          </div>
        </template>

        <template #security>
          <div class="flex flex-col gap-6">
            <UCard>
              <template #header>
                <p class="font-semibold text-highlighted">
                  {{ t("accountSettings.security.password.title") }}
                </p>
                <p class="mt-0.5 text-sm text-muted">
                  {{ t("accountSettings.security.password.subtitle") }}
                </p>
              </template>

              <UForm
                ref="passwordFormRef"
                :schema="passwordSchema"
                :state="passwordState"
                class="grid gap-4 sm:grid-cols-3"
                @submit="onPasswordSubmit"
              >
                <UFormField
                  name="current_password"
                  :label="t('accountSettings.security.password.current')"
                  required
                >
                  <UInput
                    v-model="passwordState.current_password"
                    :type="showPasswords ? 'text' : 'password'"
                    class="w-full"
                    autocomplete="current-password"
                  />
                </UFormField>
                <UFormField
                  name="new_password"
                  :label="t('auth.newPassword')"
                  :hint="t('auth.passwordMinChars')"
                  required
                >
                  <UInput
                    v-model="passwordState.new_password"
                    :type="showPasswords ? 'text' : 'password'"
                    class="w-full"
                    autocomplete="new-password"
                  />
                </UFormField>
                <UFormField
                  name="new_password_confirmation"
                  :label="t('accountSettings.security.password.confirm')"
                  required
                >
                  <UInput
                    v-model="passwordState.new_password_confirmation"
                    :type="showPasswords ? 'text' : 'password'"
                    class="w-full"
                    autocomplete="new-password"
                  />
                </UFormField>
                <div
                  class="flex flex-wrap items-center justify-between gap-3 sm:col-span-3"
                >
                  <UCheckbox
                    v-model="showPasswords"
                    :label="t('auth.showPassword')"
                  />
                  <UButton
                    type="submit"
                    :label="t('accountSettings.security.password.submit')"
                    icon="i-lucide-key-round"
                    :loading="passwordSaving"
                  />
                </div>
              </UForm>
            </UCard>

            <UCard>
              <template #header>
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <p class="font-semibold text-highlighted">
                      {{ t("accountSettings.security.twoFactor.title") }}
                    </p>
                    <p class="mt-0.5 text-sm text-muted">
                      {{
                        twoFactorEnabled
                          ? t("accountSettings.security.twoFactor.enabledIntro")
                          : t("accountSettings.security.twoFactor.intro")
                      }}
                    </p>
                  </div>
                  <UBadge
                    :color="twoFactorEnabled ? 'success' : 'neutral'"
                    variant="subtle"
                    :icon="
                      twoFactorEnabled
                        ? 'i-lucide-shield-check'
                        : 'i-lucide-shield-off'
                    "
                  >
                    {{
                      twoFactorEnabled
                        ? t("accountSettings.security.twoFactor.badgeOn")
                        : t("accountSettings.security.twoFactor.badgeOff")
                    }}
                  </UBadge>
                </div>
              </template>

              <!-- Bật: bước 1 — tạo secret -->
              <div v-if="!twoFactorEnabled && !twoFactorSetup">
                <UButton
                  :label="t('accountSettings.security.twoFactor.enable')"
                  icon="i-lucide-shield-plus"
                  :loading="twoFactorBusy"
                  @click="startTwoFactorSetup"
                />
              </div>

              <!-- Bật: bước 2 — quét QR + nhập mã -->
              <div
                v-else-if="!twoFactorEnabled && twoFactorSetup"
                class="grid gap-6 md:grid-cols-[auto_1fr]"
              >
                <!-- eslint-disable vue/no-v-html -- SVG do uqr tạo cục bộ từ otpauth_url, không phải HTML người dùng -->
                <div
                  v-if="twoFactorQrSvg"
                  class="size-44 shrink-0 overflow-hidden rounded-lg border border-default bg-white"
                  role="img"
                  :aria-label="
                    t('accountSettings.security.twoFactor.scanIntro')
                  "
                  v-html="twoFactorQrSvg"
                />
                <!-- eslint-enable vue/no-v-html -->
                <div class="flex min-w-0 flex-col gap-4">
                  <p class="text-sm text-muted">
                    {{ t("accountSettings.security.twoFactor.scanIntro") }}
                  </p>
                  <div v-if="twoFactorSetup.secret" class="min-w-0">
                    <p class="text-xs text-muted">
                      {{ t("accountSettings.security.twoFactor.manualPrefix") }}
                    </p>
                    <div class="mt-1 flex items-center gap-2">
                      <code
                        class="min-w-0 flex-1 truncate rounded-md border border-default bg-elevated/50 px-2.5 py-1.5 font-mono text-sm select-all"
                      >
                        {{ twoFactorSetup.secret }}
                      </code>
                      <UButton
                        :label="
                          secretCopied
                            ? t('accountSettings.security.twoFactor.copied')
                            : t('accountSettings.security.twoFactor.copy')
                        "
                        :icon="
                          secretCopied ? 'i-lucide-check' : 'i-lucide-copy'
                        "
                        color="neutral"
                        variant="outline"
                        size="sm"
                        @click="copySecret"
                      />
                    </div>
                  </div>
                  <UFormField
                    :label="t('accountSettings.security.twoFactor.confirmCode')"
                    :error="twoFactorError || undefined"
                    class="max-w-xs"
                  >
                    <UInput
                      v-model="twoFactorCode"
                      inputmode="numeric"
                      autocomplete="one-time-code"
                      maxlength="6"
                      class="w-full font-mono tracking-widest"
                      @keydown.enter.prevent="confirmTwoFactorSetup"
                    />
                  </UFormField>
                  <div class="flex gap-2">
                    <UButton
                      :label="t('accountSettings.security.twoFactor.confirm')"
                      :loading="twoFactorBusy"
                      @click="confirmTwoFactorSetup"
                    />
                    <UButton
                      :label="t('common.cancel')"
                      color="neutral"
                      variant="outline"
                      :disabled="twoFactorBusy"
                      @click="resetTwoFactorForm"
                    />
                  </div>
                </div>
              </div>

              <!-- Đang bật: tắt cần mật khẩu + TOTP -->
              <div v-else-if="!twoFactorDisabling">
                <UButton
                  :label="t('accountSettings.security.twoFactor.disableBtn')"
                  icon="i-lucide-shield-off"
                  color="error"
                  variant="soft"
                  @click="twoFactorDisabling = true"
                />
              </div>

              <div v-else class="flex flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-2 md:max-w-2xl">
                  <UFormField :label="t('common.password')" required>
                    <UInput
                      v-model="twoFactorPassword"
                      type="password"
                      class="w-full"
                      autocomplete="current-password"
                    />
                  </UFormField>
                  <UFormField
                    :label="t('accountSettings.security.twoFactor.disableTotp')"
                    required
                  >
                    <UInput
                      v-model="twoFactorCode"
                      inputmode="numeric"
                      autocomplete="one-time-code"
                      maxlength="6"
                      class="w-full font-mono tracking-widest"
                      @keydown.enter.prevent="submitTwoFactorDisable"
                    />
                  </UFormField>
                </div>
                <p v-if="twoFactorError" class="text-sm text-error">
                  {{ twoFactorError }}
                </p>
                <div class="flex gap-2">
                  <UButton
                    :label="
                      t('accountSettings.security.twoFactor.confirmDisable')
                    "
                    color="error"
                    :loading="twoFactorBusy"
                    @click="submitTwoFactorDisable"
                  />
                  <UButton
                    :label="t('common.cancel')"
                    color="neutral"
                    variant="outline"
                    :disabled="twoFactorBusy"
                    @click="resetTwoFactorForm"
                  />
                </div>
              </div>
            </UCard>

            <UCard :ui="{ body: 'p-0 sm:p-0' }">
              <template #header>
                <div class="flex flex-wrap items-start justify-between gap-3">
                  <div>
                    <p class="font-semibold text-highlighted">
                      {{ t("accountSettings.security.sessions.title") }}
                    </p>
                    <p class="mt-0.5 text-sm text-muted">
                      {{ t("accountSettings.security.sessions.subtitle") }}
                    </p>
                  </div>
                  <UButton
                    :label="t('accountSettings.security.sessions.revokeAll')"
                    icon="i-lucide-log-out"
                    color="error"
                    variant="soft"
                    :disabled="sessionsLoading"
                    @click="revokeAllOpen = true"
                  />
                </div>
              </template>

              <div v-if="sessionsLoading" class="space-y-3 p-4 sm:p-6">
                <USkeleton v-for="i in 3" :key="i" class="h-12 w-full" />
              </div>

              <UAlert
                v-else-if="sessionsError"
                class="m-4 sm:m-6"
                color="error"
                variant="subtle"
                icon="i-lucide-circle-alert"
                :title="t('common.loadErrorTitle')"
                :description="sessionsError"
                :actions="[
                  {
                    label: t('common.retry'),
                    onClick: () => {
                      void loadSessions();
                    },
                  },
                ]"
              />

              <p
                v-else-if="!sessions.length"
                class="p-6 text-center text-sm text-muted"
              >
                {{ t("accountSettings.security.sessions.empty") }}
              </p>

              <ul v-else class="divide-y divide-default">
                <li
                  v-for="session in sessions"
                  :key="session.id"
                  class="flex items-center gap-4 px-4 py-3 sm:px-6"
                >
                  <UIcon
                    :name="sessionIcon(session.device_label)"
                    class="size-5 shrink-0 text-muted"
                  />
                  <div class="min-w-0 flex-1">
                    <p
                      class="flex items-center gap-2 truncate text-sm font-medium text-highlighted"
                    >
                      <span class="truncate">{{
                        session.device_label ||
                        t("accountSettings.security.sessions.unknownDevice")
                      }}</span>
                      <UBadge
                        v-if="session.is_current"
                        color="primary"
                        variant="subtle"
                        size="sm"
                      >
                        {{ t("accountSettings.security.sessions.current") }}
                      </UBadge>
                    </p>
                    <p class="truncate text-xs text-muted">
                      {{
                        [
                          session.ip_address,
                          session.last_used_at
                            ? `${t("accountSettings.security.sessions.lastUsed")}: ${formatDateTime(session.last_used_at)}`
                            : "",
                        ]
                          .filter(Boolean)
                          .join(" · ") || dash
                      }}
                    </p>
                  </div>
                  <UButton
                    v-if="!session.is_current"
                    icon="i-lucide-x"
                    color="neutral"
                    variant="ghost"
                    :aria-label="
                      t('accountSettings.security.sessions.revokeAria')
                    "
                    :loading="revokingSessionId === session.id"
                    @click="revokeSession(session.id)"
                  />
                </li>
              </ul>
            </UCard>
          </div>
        </template>
      </UTabs>
    </div>

    <CommonModal
      v-model:open="revokeAllOpen"
      size="md"
      :title="t('accountSettings.security.sessions.revokeAll')"
      dismissible
    >
      <template #body>
        <p class="text-sm text-default">
          {{ t("accountSettings.security.sessions.revokeAllConfirm") }}
        </p>
      </template>
      <template #footer>
        <UButton
          :label="t('common.cancel')"
          color="neutral"
          variant="outline"
          :disabled="revokingAll"
          @click="revokeAllOpen = false"
        />
        <UButton
          :label="t('accountSettings.security.sessions.revokeAll')"
          color="error"
          icon="i-lucide-log-out"
          :loading="revokingAll"
          @click="revokeAllSessions"
        />
      </template>
    </CommonModal>
  </NuxtLayout>
</template>
