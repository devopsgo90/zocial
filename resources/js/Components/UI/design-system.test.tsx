import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { Search } from 'lucide-react';

import Button from '@/Components/UI/Button';
import { Input, Textarea } from '@/Components/UI/Input';
import Modal from '@/Components/UI/Modal';
import Card, { CardHeader, CardTitle } from '@/Components/UI/Card';
import Avatar from '@/Components/UI/Avatar';

describe('Button', () => {
    it('renders a button with its label', () => {
        render(<Button>Post it</Button>);
        expect(screen.getByRole('button', { name: 'Post it' })).toBeInTheDocument();
    });

    it('fires onClick when pressed', async () => {
        const onClick = vi.fn();
        const user = userEvent.setup();
        render(<Button onClick={onClick}>Save</Button>);
        await user.click(screen.getByRole('button'));
        expect(onClick).toHaveBeenCalledTimes(1);
    });

    it('is disabled when the disabled prop is set', () => {
        render(<Button disabled>Nope</Button>);
        expect(screen.getByRole('button')).toBeDisabled();
    });

    it('disables itself and shows a spinner while loading, keeping children', () => {
        render(<Button loading>Sending</Button>);
        const btn = screen.getByRole('button');
        expect(btn).toBeDisabled();
        expect(btn.querySelector('svg')).not.toBeNull();
        expect(btn).toHaveTextContent('Sending');
    });

    it('applies variant, size and block class tokens', () => {
        render(
            <Button variant="danger" size="sm" block className="extra">
                X
            </Button>,
        );
        const btn = screen.getByRole('button');
        expect(btn.className).toContain('bg-red-600');
        expect(btn.className).toContain('h-8');
        expect(btn.className).toContain('w-full');
        expect(btn.className).toContain('extra');
    });
});

describe('Input', () => {
    it('associates the label with the input', () => {
        render(<Input label="Email" type="email" />);
        const input = screen.getByLabelText('Email');
        expect(input).toHaveAttribute('type', 'email');
    });

    it('surfaces the error message instead of the hint', () => {
        render(<Input label="Username" hint="3-30 chars" error="Username is taken" />);
        expect(screen.getByText('Username is taken')).toBeInTheDocument();
        expect(screen.queryByText('3-30 chars')).toBeNull();
    });

    it('switches to error styling when invalid', () => {
        render(<Input label="Email" error="Required" />);
        expect(screen.getByLabelText('Email').className).toContain('border-red-400');
    });

    it('marks required fields and forwards typing to onChange', async () => {
        const onChange = vi.fn();
        const user = userEvent.setup();
        render(<Input label="Body" required onChange={onChange} />);
        expect(screen.getByText('*')).toBeInTheDocument();
        await user.type(screen.getByLabelText(/^Body/), 'hi');
        expect(onChange).toHaveBeenCalledTimes(2);
    });

    it('renders an icon when provided', () => {
        const { container } = render(<Input label="Search" icon={Search} />);
        expect(container.querySelector('svg')).not.toBeNull();
    });

    it('renders a textarea with label and error', () => {
        render(<Textarea label="Bio" error="Too long" rows={6} />);
        expect(screen.getByLabelText('Bio').tagName).toBe('TEXTAREA');
        expect(screen.getByText('Too long')).toBeInTheDocument();
    });
});

describe('Modal', () => {
    it('renders nothing while closed', () => {
        render(
            <Modal show={false} onClose={() => {}}>
                hidden
            </Modal>,
        );
        expect(screen.queryByText('hidden')).toBeNull();
    });

    it('renders title, content and dialog semantics when open', () => {
        render(
            <Modal show onClose={() => {}} title="Confirm delete">
                Are you sure?
            </Modal>,
        );
        expect(screen.getByRole('dialog')).toHaveAttribute('aria-modal', 'true');
        expect(screen.getByRole('heading', { name: 'Confirm delete' })).toBeInTheDocument();
        expect(screen.getByText('Are you sure?')).toBeInTheDocument();
    });

    it('closes via the header button', async () => {
        const onClose = vi.fn();
        const user = userEvent.setup();
        render(
            <Modal show onClose={onClose} title="Share">
                body
            </Modal>,
        );
        await user.click(screen.getByLabelText('Close'));
        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('closes on Escape', () => {
        const onClose = vi.fn();
        render(
            <Modal show onClose={onClose}>
                body
            </Modal>,
        );
        fireEvent.keyDown(document, { key: 'Escape' });
        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('closes on backdrop mousedown but not on panel clicks', async () => {
        const onClose = vi.fn();
        const user = userEvent.setup();
        render(
            <Modal show onClose={onClose}>
                <p>panel text</p>
            </Modal>,
        );
        await user.click(screen.getByText('panel text'));
        expect(onClose).not.toHaveBeenCalled();
        fireEvent.mouseDown(screen.getByRole('dialog'));
        expect(onClose).toHaveBeenCalledTimes(1);
    });

    it('locks body scroll while open and restores it on close', () => {
        const { rerender } = render(
            <Modal show onClose={() => {}}>
                body
            </Modal>,
        );
        expect(document.body.style.overflow).toBe('hidden');
        rerender(
            <Modal show={false} onClose={() => {}}>
                body
            </Modal>,
        );
        expect(document.body.style.overflow).toBe('');
    });
});

describe('Card', () => {
    it('renders children inside a section', () => {
        const { container } = render(<Card>content</Card>);
        expect(container.querySelector('section')).toHaveTextContent('content');
    });

    it('is padded by default and unpadded on demand', () => {
        const { container, rerender } = render(<Card>x</Card>);
        expect(container.querySelector('section')!.className).toContain('p-4');
        rerender(
            <Card padded={false}>
                x
            </Card>,
        );
        expect(container.querySelector('section')!.className).not.toContain('p-4');
    });

    it('merges custom classes and exposes title/header helpers', () => {
        render(
            <Card className="mt-6">
                <CardHeader>
                    <CardTitle>Friends</CardTitle>
                </CardHeader>
                body
            </Card>,
        );
        const card = document.querySelector('section')!;
        expect(card.className).toContain('mt-6');
        expect(screen.getByRole('heading', { level: 2, name: 'Friends' })).toBeInTheDocument();
    });
});

describe('Avatar', () => {
    it('shows the image when a src is present', () => {
        render(<Avatar src="/media/avatars/a.webp" name="Jane Doe" />);
        const img = screen.getByRole('img');
        expect(img).toHaveAttribute('alt', 'Jane Doe');
    });

    it('falls back to initials without a src', () => {
        render(<Avatar src={null} name="jane doe" />);
        expect(screen.getByLabelText('jane doe')).toHaveTextContent('JD');
    });

    it('renders the online indicator with a tooltip', () => {
        render(<Avatar name="Jane Doe" online />);
        expect(screen.getByTitle('Online')).toBeInTheDocument();
    });

    it('wraps in a link when href is given', () => {
        render(<Avatar name="Jane Doe" href="/u/jane" />);
        expect(screen.getByRole('link')).toHaveAttribute('href', '/u/jane');
    });

    it('sizes the box from the size prop', () => {
        render(<Avatar name="Jane Doe" size="lg" />);
        expect(screen.getByLabelText('Jane Doe')).toHaveStyle({ width: '56px' });
    });
});
