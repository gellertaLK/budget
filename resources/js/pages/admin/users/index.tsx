import { Head, Link, router, usePage } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { activate, create, deactivate, edit } from '@/routes/admin/users';

type AdminUser = {
    id: number;
    name: string;
    username: string;
    isAdmin: boolean;
    isActive: boolean;
};

type Props = {
    users: AdminUser[];
};

export default function UsersIndex({ users }: Props) {
    const { auth } = usePage().props;

    function toggle(user: AdminUser) {
        if (
            user.isActive &&
            !window.confirm(`Biztosan letiltod: ${user.name}?`)
        ) {
            return;
        }

        router.patch(
            (user.isActive ? deactivate(user.id) : activate(user.id)).url,
            {},
            { preserveScroll: true },
        );
    }

    const badges = (user: AdminUser) => (
        <div className="flex flex-wrap gap-1">
            <Badge variant={user.isActive ? 'secondary' : 'destructive'}>
                {user.isActive ? 'Aktív' : 'Letiltva'}
            </Badge>
            {user.isAdmin && <Badge variant="outline">Admin</Badge>}
        </div>
    );

    const actions = (user: AdminUser) => (
        <div className="flex gap-2">
            <Button variant="outline" size="sm" asChild>
                <Link href={edit(user.id)}>Szerkesztés</Link>
            </Button>
            {(!user.isActive || user.id !== auth.user?.id) && (
                <Button
                    variant="outline"
                    size="sm"
                    onClick={() => toggle(user)}
                >
                    {user.isActive ? 'Letiltás' : 'Engedélyezés'}
                </Button>
            )}
        </div>
    );

    return (
        <>
            <Head title="Felhasználók" />

            <div className="space-y-6 p-4">
                <div className="flex items-start justify-between gap-4">
                    <Heading
                        title="Felhasználók"
                        description={`${users.length} felhasználó`}
                    />
                    <Button asChild>
                        <Link href={create()}>Új felhasználó</Link>
                    </Button>
                </div>

                <table className="hidden w-full text-left text-sm md:table">
                    <thead className="border-b text-muted-foreground">
                        <tr>
                            <th className="py-2 pr-4 font-medium">Név</th>
                            <th className="py-2 pr-4 font-medium">
                                Felhasználónév
                            </th>
                            <th className="py-2 pr-4 font-medium">Állapot</th>
                            <th className="py-2 font-medium" />
                        </tr>
                    </thead>
                    <tbody>
                        {users.map((user) => (
                            <tr key={user.id} className="border-b">
                                <td className="py-2 pr-4 font-medium">
                                    {user.name}
                                </td>
                                <td className="py-2 pr-4">{user.username}</td>
                                <td className="py-2 pr-4">{badges(user)}</td>
                                <td className="py-2">{actions(user)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>

                <ul className="space-y-3 md:hidden">
                    {users.map((user) => (
                        <li
                            key={user.id}
                            className="space-y-3 rounded-lg border p-3"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <p className="font-medium">{user.name}</p>
                                    <p className="text-xs text-muted-foreground">
                                        {user.username}
                                    </p>
                                </div>
                                {badges(user)}
                            </div>
                            {actions(user)}
                        </li>
                    ))}
                </ul>
            </div>
        </>
    );
}
