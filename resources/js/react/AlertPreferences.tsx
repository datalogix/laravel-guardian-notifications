import { useForm } from "@inertiajs/react";
import type { FormEvent } from "react";
import Alert from "./components/Alert";
import Button from "./components/Button";
import Checkbox from "./components/Checkbox";
import AuthenticatedLayout from "./components/AuthenticatedLayout";
import { useFocusOnError } from "./components/useFocusOnError";
import { useTranslator } from "./components/useTranslator";

interface Props {
    alerts: Record<string, string>;
    enabled: Record<string, boolean>;
    status: string | null;
    endpoints: { submit: string };
}

export default function AlertPreferences({
    alerts,
    enabled,
    status,
    endpoints,
}: Props) {
    const t = useTranslator();
    const [formRef, focusOnError] = useFocusOnError();

    const { data, setData, post, processing, errors } = useForm({
        enabled: { ...enabled },
    });
    const error = (errors as Record<string, string | undefined>).enabled;

    function submit(event: FormEvent) {
        event.preventDefault();
        post(endpoints.submit, { preserveScroll: true, onError: focusOnError });
    }

    return (
        <AuthenticatedLayout
            title={t("Security alerts")}
            description={t(
                "Choose which of these alerts you get. The others always come.",
            )}
            status={status}
        >
            {error && (
                <Alert variant="danger" tabIndex={-1}>
                    {error}
                </Alert>
            )}

            <form ref={formRef} className="space-y-4" onSubmit={submit}>
                {Object.entries(alerts).map(([event, label]) => (
                    <Checkbox
                        key={event}
                        name={`enabled.${event}`}
                        checked={data.enabled[event] ?? false}
                        onChange={(checked) =>
                            setData("enabled", {
                                ...data.enabled,
                                [event]: checked,
                            })
                        }
                    >
                        {label}
                    </Checkbox>
                ))}

                <Button type="submit" full processing={processing}>
                    {t("Save")}
                </Button>
            </form>
        </AuthenticatedLayout>
    );
}
