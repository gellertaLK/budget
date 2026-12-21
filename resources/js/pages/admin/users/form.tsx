import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store, update } from '@/routes/admin/users';

type Props = {
    user: { id: number; name: string; username: string } | null;
};

export default function UserForm({ user }: Props) {
    const form = useForm({
        name: user?.name ?? '',
        username: user?.username ?? '',
        password: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(user ? update(user.id) : store(), {
            onSuccess: () => form.reset('password'),
        });
    }

    const title = user ? 'Felhasználó szerkesztése' : 'Új felhasználó';

    return (
        <>
            <Head title={title} />

            <form onSubmit={submit} className="max-w-xl space-y-6 p-4">
                <Heading title={title} />

                <div className="grid gap-2">
                    <Label htmlFor="name">Név</Label>
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        autoFocus
                        required
                    />
                    <InputError message={form.errors.name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="username">Felhasználónév</Label>
                    <Input
                        id="username"
                        value={form.data.username}
                        onChange={(e) =>
                            form.setData('username', e.target.value)
                        }
                        autoCapitalize="none"
                        autoComplete="off"
                        required
                    />
                    <p className="text-xs text-muted-foreground">
                        Csak kisbetű, szám, kötőjel és aláhúzás; a nagybetűt
                        kisbetűre alakítjuk.
                    </p>
                    <InputError message={form.errors.username} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="password">Jelszó</Label>
                    <PasswordInput
                        id="password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        autoComplete="new-password"
                        required={!user}
                    />
                    {user && (
                        <p className="text-xs text-muted-foreground">
                            Hagyd üresen, ha nem változik.
                        </p>
                    )}
                    <InputError message={form.errors.password} />
                </div>

                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>
                        Mentés
                    </Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Mégse</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}
