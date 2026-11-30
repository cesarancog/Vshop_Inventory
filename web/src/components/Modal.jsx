import { useEffect, useId, useRef, useState } from 'react';
import { X } from 'lucide-react';
import { Button, IconButton, Textarea, cx } from './ui';

/** Built on <dialog>, which provides focus trapping and Escape to close. */
export function Modal({ title, description, onClose, size = 'md', children, footer, onSubmit }) {
  const ref = useRef(null);
  const titleId = useId();

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog.open) dialog.showModal();
    return () => dialog.close();
  }, []);

  const Body = onSubmit ? 'form' : 'div';
  const bodyProps = onSubmit
    ? {
        noValidate: true,
        onSubmit: (event) => {
          event.preventDefault();
          onSubmit();
        },
      }
    : {};

  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onCancel={(event) => {
        event.preventDefault();
        onClose();
      }}
      className={cx(
        'animate-rise m-auto max-h-[92vh] w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl border border-line-strong bg-surface p-0 text-ink shadow-2xl backdrop:bg-black/70 backdrop:backdrop-blur-sm',
        size === 'sm' && 'max-w-md',
        size === 'md' && 'max-w-xl',
        size === 'lg' && 'max-w-3xl',
      )}
    >
      <Body className="flex max-h-[92vh] flex-col" {...bodyProps}>
        <header className="flex items-start justify-between gap-3 border-b border-line px-5 py-4">
          <div>
            <h2 id={titleId} className="text-base font-semibold">
              {title}
            </h2>
            {description && <p className="mt-0.5 text-xs text-muted">{description}</p>}
          </div>
          <IconButton icon={X} label="Close" onClick={onClose} />
        </header>
        <div className="overflow-y-auto p-5">{children}</div>
        {footer && <footer className="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-3">{footer}</footer>}
      </Body>
    </dialog>
  );
}

export function ModalActions({ onClose, loading, label = 'Save', variant = 'primary', disabled }) {
  return (
    <>
      <Button variant="ghost" onClick={onClose}>
        Cancel
      </Button>
      <Button type="submit" variant={variant} loading={loading} disabled={disabled}>
        {label}
      </Button>
    </>
  );
}

/** Confirmation dialog, optionally asking for a written reason. */
export function ConfirmDialog({ title, message, confirmLabel = 'Confirm', danger = true, reason, loading, error, onConfirm, onClose }) {
  const [text, setText] = useState('');

  return (
    <Modal
      title={title}
      size="sm"
      onClose={onClose}
      onSubmit={() => onConfirm(text.trim())}
      footer={
        <ModalActions
          onClose={onClose}
          loading={loading}
          label={confirmLabel}
          variant={danger ? 'danger' : 'primary'}
          disabled={reason && text.trim().length < 5}
        />
      }
    >
      <p className="text-sm text-muted">{message}</p>
      {reason && (
        <Textarea className="mt-4" label={reason} required value={text} onChange={(e) => setText(e.target.value)} hint="At least 5 characters." error={error} maxLength={255} />
      )}
    </Modal>
  );
}
