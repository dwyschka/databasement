import { useState } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Modal } from '@/components/ui/modal';
import { __ } from '@/lib/i18n';

interface UrlFillModalProps<Parts> {
    open: boolean;
    onClose: () => void;
    /** The dialog's title, such as "Fill in from an SSH URL". */
    title: string;
    /** The label of the URL field. */
    label: string;
    placeholder: string;
    /** Shown when the text is there but is not a URL of this kind. */
    invalid: string;
    parse: (value: string) => Parts | null;
    /** Whether the URL names everything the fields need. */
    complete: (parts: Parts) => boolean;
    /** What the URL resolved to, as the fields will show it. */
    describe: (parts: Parts) => string;
    onApply: (parts: Parts) => void;
}

/**
 * One URL pasted into a dialog, written into the fields it names: the SSH
 * tunnel and the connection itself both hand out URLs of their own.
 */
export function UrlFillModal<Parts>({
    open,
    onClose,
    title,
    label,
    placeholder,
    invalid,
    parse,
    complete,
    describe,
    onApply,
}: UrlFillModalProps<Parts>) {
    const [value, setValue] = useState('');
    const parts = parse(value);
    const ready = parts !== null && complete(parts);

    const close = () => {
        setValue('');
        onClose();
    };

    const apply = () => {
        if (!ready) {
            return;
        }

        onApply(parts);
        close();
    };

    return (
        <Modal
            open={open}
            onClose={close}
            title={title}
            separator
            actions={
                <>
                    <Button label={__('Cancel')} onClick={close} />
                    <Button label={__('Fill in fields')} className="btn-primary" disabled={!ready} onClick={apply} />
                </>
            }
        >
            <Input
                label={label}
                placeholder={placeholder}
                autoComplete="off"
                value={value}
                hint={ready ? describe(parts) : undefined}
                error={value.trim() !== '' && !ready ? invalid : undefined}
                onChange={(event) => setValue(event.target.value)}
                onKeyDown={(event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        apply();
                    }
                }}
            />
        </Modal>
    );
}
