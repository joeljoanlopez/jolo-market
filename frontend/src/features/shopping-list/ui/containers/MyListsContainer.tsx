import { Plus } from 'lucide-react';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';

import { Button } from '@/shared/ui/atoms/Button/Button';
import { Icon } from '@/shared/ui/atoms/Icon/Icon';
import { Text } from '@/shared/ui/atoms/Text/Text';

import { useCreateList, useMyLists, type CreateListError } from '../../application/useMyLists';
import { CreateListForm } from '../components/CreateListForm';
import { MyListsList } from '../components/MyListsList';

/** The "My lists" section of the home page, with the create-list form. */
export function MyListsContainer() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const myLists = useMyLists();
  const createList = useCreateList();
  const [name, setName] = useState('');
  const [creating, setCreating] = useState(false);
  const titleId = useId();
  const createErrors: Record<CreateListError, string> = {
    invalid: t('lists.create.invalid'),
    failed: t('lists.create.failed'),
  };

  return (
    <section aria-labelledby={titleId} className="flex flex-col gap-4">
      <div className="flex items-center justify-between gap-3">
        <span id={titleId}>
          <Text as="h2" size="xl" weight="bold">
            {t('lists.mine.title')}
          </Text>
        </span>
        {!creating && (
          <Button
            className="h-11"
            onClick={() => {
              setCreating(true);
            }}
          >
            <Icon icon={Plus} size="sm" />
            {t('lists.create.open')}
          </Button>
        )}
      </div>
      {creating && (
        <CreateListForm
          name={name}
          pending={createList.pending}
          error={createList.error === null ? null : createErrors[createList.error]}
          onNameChange={setName}
          onSubmit={() => {
            createList.create(name, (listId) => {
              setCreating(false);
              setName('');
              void navigate(`/lists/${listId}`);
            });
          }}
          onCancel={() => {
            setCreating(false);
            setName('');
          }}
        />
      )}
      {myLists.status === 'loading' ? (
        <div role="status">
          <Text tone="muted">{t('lists.mine.loading')}</Text>
        </div>
      ) : null}
      {myLists.status === 'error' ? (
        <div className="flex flex-col items-start gap-3">
          <Text>{t('lists.mine.loadFailed')}</Text>
          <Button variant="secondary" onClick={myLists.retry}>
            {t('lists.mine.retry')}
          </Button>
        </div>
      ) : null}
      {myLists.status === 'success' ? (
        <MyListsList
          lists={myLists.lists}
          onCreate={() => {
            setCreating(true);
          }}
        />
      ) : null}
    </section>
  );
}
