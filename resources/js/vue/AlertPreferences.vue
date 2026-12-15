<script setup lang="ts">
import { useForm } from "@inertiajs/vue3";
import { computed } from "vue";
import Alert from "./components/Alert.vue";
import Button from "./components/Button.vue";
import Checkbox from "./components/Checkbox.vue";
import AuthenticatedLayout from "./components/AuthenticatedLayout.vue";
import { useTranslator } from "./components/useTranslator";
import { useFocusOnError } from "./components/useFocusOnError";

const t = useTranslator();
const focusOnError = useFocusOnError();

const props = defineProps<{
    alerts: Record<string, string>;
    enabled: Record<string, boolean>;
    status: string | null;
    endpoints: { submit: string };
}>();

const form = useForm({ enabled: { ...props.enabled } });
const error = computed(
    () => (form.errors as Record<string, string | undefined>).enabled,
);

function submit() {
    form.post(props.endpoints.submit, {
        preserveScroll: true,
        onError: focusOnError,
    });
}
</script>

<template>
    <AuthenticatedLayout
        :title="t('Security alerts')"
        :description="
            t('Choose which of these alerts you get. The others always come.')
        "
        :status="status"
    >
        <Alert v-if="error" variant="danger" tabindex="-1">{{ error }}</Alert>

        <form ref="formElement" class="space-y-4" @submit.prevent="submit">
            <Checkbox
                v-for="(label, event) in alerts"
                :key="event"
                :model-value="form.enabled[event] ?? false"
                :name="`enabled.${event}`"
                @update:model-value="
                    (enabled: boolean) => (form.enabled[event] = enabled)
                "
            >
                {{ label }}
            </Checkbox>

            <Button type="submit" full :processing="form.processing">{{
                t("Save")
            }}</Button>
        </form>
    </AuthenticatedLayout>
</template>
