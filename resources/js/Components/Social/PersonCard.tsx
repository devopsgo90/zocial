import { Link } from '@inertiajs/react';
import Avatar from '@/Components/UI/Avatar';
import Badge from '@/Components/UI/Badge';
import Card from '@/Components/UI/Card';
import PersonActions from '@/Components/Social/PersonActions';
import { UserCheck, UserRound } from 'lucide-react';
import type { Person } from '@/Types';

interface Props {
    person: Person;
    /** Right-side custom actions to render instead of the default PersonActions. */
    actions?: React.ReactNode;
    showMutual?: boolean;
    showFollowers?: boolean;
    footer?: React.ReactNode;
}

/** Standard user card for friends / connections / search grids (TASK-108/111/118). */
export default function PersonCard({ person, actions, showMutual = true, showFollowers = false, footer }: Props) {
    return (
        <Card className="flex flex-col items-center text-center transition hover:shadow-pop">
            <Link href={`/u/${person.username}`}>
                <span className="relative inline-block">
                    <Avatar src={person.avatar_url} name={person.name} size="lg" online={person.online} />
                </span>
            </Link>
            <Link href={`/u/${person.username}`} className="mt-2 line-clamp-1 font-bold text-ink hover:text-primary-dark">
                {person.name}
            </Link>
            <p className="text-xs text-ink-soft">@{person.username}</p>

            {person.bio && <p className="mt-1.5 line-clamp-2 text-xs text-ink-soft">{person.bio}</p>}

            <div className="mt-2 flex flex-wrap items-center justify-center gap-1.5 text-xs text-ink-soft">
                {showMutual && person.mutual_count > 0 && (
                    <Badge tone="neutral">
                        <UserRound size={11} className="mr-1" /> {person.mutual_count} mutual
                    </Badge>
                )}
                {person.friend_status === 'friends' && (
                    <Badge tone="primary">
                        <UserCheck size={11} className="mr-1" /> Friends
                    </Badge>
                )}
                {showFollowers && <span>{person.followers_count.toLocaleString()} followers</span>}
            </div>

            <div className="mt-3 w-full">{actions ?? <PersonActions person={person} />}</div>
            {footer}
        </Card>
    );
}
