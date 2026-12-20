<?php

declare(strict_types=1);

namespace App\Service;

use App\Form\Entity\ListSearch;
use App\Form\ListFindType;
use App\Repository\BaseRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class PagerService
{
    private int $limit;
    private int $page;
    private FormInterface $form;
    private mixed $searchValue;
    /** @var string|array<string, mixed>|null */
    private string|array|null $searchType;
    private Request $request;
    /** @var BaseRepository<object>|null */
    private ?BaseRepository $repository = null;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly OrderBy $orderBy,
        private readonly FormFactoryInterface $formFactory,
        private readonly EntityManagerInterface $entityManager,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function getLimit(int $defLimit = 10): int
    {
        if (isset($this->limit)) {
            return $this->limit;
        }

        $request = $this->getRequest();

        if (!$request) {
            $this->limit = $defLimit;

            return $this->limit;
        }

        $limit = $request->query->getInt('limit', $defLimit);

        // Nombre de lignes choisi dans l'interface : 25, 50 ou 100 ; sinon valeur par défaut du contrôleur.
        $this->limit = \in_array($limit, [25, 50, 100], true) ? $limit : $defLimit;
        $max = max($defLimit, 100);
        $this->limit = min($max, max(1, $this->limit));

        return $this->limit;
    }

    public function setLimit(int $limit): self
    {
        // Le nombre de lignes choisi dans l'interface (25, 50 ou 100) prime sur la valeur par défaut du contrôleur.
        $asked = $this->getRequest()?->query->getInt('limit') ?? 0;
        $this->limit = \in_array($asked, [25, 50, 100], true) ? $asked : $limit;

        return $this;
    }

    public function getRequest(): ?Request
    {
        if (isset($this->request)) {
            return $this->request;
        }

        $this->request = $this->requestStack->getCurrentRequest();

        return $this->request;
    }

    public function setRequest(Request $request): self
    {
        $this->request = $request;
        $this->orderBy->getFromRequest($request); // reload

        return $this;
    }

    public function getPage(int $defPage = 1): int
    {
        if (isset($this->page)) {
            return $this->page;
        }

        $defPage = max(1, $defPage);

        $request = $this->getRequest();

        if (!$request) {
            $this->page = $defPage;

            return $this->page;
        }

        $page = $request->query->getInt('page', $defPage);

        if (!is_numeric($page)) {
            $this->page = $defPage;

            return $this->page;
        }

        // Page can be lower than 1
        $this->page = max(1, $page);

        return $this->page;
    }

    /**
     * Return all orders as a string for link.
     * First link will order by ASC
     * Second will order by DESC
     * Third will not order by.
     *
     * @param array<string, mixed>|null $params
     */
    public function getSearchOrderPathLinkForField(string $field, ?string $route = null, ?array $params = null): string
    {
        $request = $this->getRequest();

        $route ??= $request?->attributes->get('_route') ?? 'homepage';
        $params ??= $request?->attributes->get('_route_params') ?? [];
        $params = [...$params, ...($request?->query->all() ?? [])];
        $params['q'] = $this->getSearchValue();
        $params['t'] = $this->getSearchType();

        $orders = $this->getOrderBy()->getOrders();

        $orders[$field] = $this->getOrderBy()->getNextDirForLink($orders[$field] ?? null);

        if (null === $orders[$field]) {
            unset($orders[$field]);
        }

        $s = '';
        foreach ($orders as $by => $sort) {
            $s .= OrderBy::ASC === $sort || '' === $sort ? '' : '-';
            $s .= $by . ',';
        }

        $params['order_by'] = trim($s, ',');

        return $this->urlGenerator->generate($route, $params);
    }

    public function getSearchValue(): mixed
    {
        if (isset($this->searchValue)) {
            return $this->searchValue;
        }

        $this->searchValue = null;
        $this->loadForm();

        return $this->searchValue;
    }

    private function loadForm(): void
    {
        $form = $this->getForm();

        if (!new ($form->getConfig()->getDataClass())() instanceof ListSearch) {
            return;
        }

        // handle Get search
        $this->searchValue = $this->getRequest()?->query->get('search') ?? $this->getRequest()?->query->get('q');
        $this->searchType = $this->getRequest()?->query->get('searchType') ?? $this->getRequest()?->query->get('t');

        if ($form->isSubmitted() && $form->isValid() && ($data = $form->getData())) {
            /* @var ListSearch $data */
            $this->searchType = $data->getType();
            $this->searchValue = $data->getValue();
        }
    }

    /** @param array<string, mixed> $options */
    public function getForm(?string $type = null, ?ListSearch $data = null, array $options = []): FormInterface
    {
        if (isset($this->form)) {
            return $this->form;
        }

        // If we set a DataClass that's extends ListSearch (Entity doesn't have a BaseEntity)
        if (!$data && $this->getRepository()) {
            $entity = new ($this->getRepository()->getClassName())();
            if ($entity instanceof ListSearch || is_subclass_of($entity::class, ListSearch::class)) {
                $data = $entity;
            }
        }
        $data ??= new ListSearch();
        assert($data instanceof ListSearch);
        if (empty($options)) {
            $typeChoicesOverride = $data->getTypeChoices();

            if (empty($typeChoicesOverride) && $this->getRepository()) {
                $typeChoicesOverride = [
                    'type_choices' => [
                        'required' => true,
                        'label' => 'Rechercher dans',
                        'choices' => [],
                    ],
                ];

                foreach ($this->getRepository()->searchAttributes() as $searchKey => $searchAttribute) {
                    if (!is_string($searchAttribute)) {
                        continue;
                    }

                    $attribute = $searchKey;
                    $label = $searchAttribute;
                    if (\is_int($searchKey)) {
                        $label = $this->getRepository()->translateAttribute($searchAttribute);
                        $attribute = $searchAttribute;
                    }

                    if (!is_string($attribute)) {
                        continue;
                    }

                    $typeChoicesOverride['type_choices']['choices'][$label] = $this->getRepository()->getAttributeWhereName($attribute);
                }
            }

            $options = $typeChoicesOverride;
        }

        // may from GET
        if (empty($data->getValue()) && ($search = $this->getRequest()?->query->get('search') ?? $this->getRequest()?->query->get('q'))) {
            $data->setValue($search);
            $this->searchValue = $search;
        }

        if (empty($data->getType()) && ($queryType = $this->getRequest()?->query->get('searchType') ?? $this->getRequest()?->query->get('t'))) {
            $data->setType($queryType);
            $this->searchType = $queryType;
        }

        $this->form = $this->formFactory->create(type: $type ?? ListFindType::class, data: $data, options: $options);

        if ($request = $this->getRequest()) {
            $this->form->handleRequest($request);
        }

        return $this->form;
    }

    /**
     * @return BaseRepository<object>|null
     */
    public function getRepository(): ?BaseRepository
    {
        return $this->repository;
    }

    /**
     * @param BaseRepository<object> $repository
     */
    public function setRepository(BaseRepository $repository): self
    {
        $this->repository = $repository;

        return $this;
    }

    /** @return string|array<string, mixed>|null */
    public function getSearchType(): string|array|null
    {
        if (isset($this->searchType)) {
            return $this->searchType;
        }

        $this->searchType = null;
        $this->loadForm();

        return $this->searchType;
    }

    public function getOrderBy(): OrderBy
    {
        return $this->orderBy;
    }

    public function isAsc(string $field): bool
    {
        $dir = $this->getOrderBy()->getOrders()[$field] ?? OrderBy::ASC;

        return !('-' === $dir || OrderBy::DESC === $dir);
    }

    public function isInOrder(string $field): bool
    {
        return isset($this->orderBy->getOrders()[$field]);
    }

    public function setDefaultOrderBy(string $orderBy): self
    {
        $this->orderBy->setDefaultOrderDir($orderBy);

        return $this;
    }

    /** @param array<string, string> $orders */
    public function setDefaultOrdersBy(array $orders): self
    {
        $this->orderBy->setDefaultOrders($orders);

        if (!empty($this->orderBy->getOrders())) {
            return $this;
        }

        $this->orderBy->setOrders($orders);

        return $this;
    }

    /** @param array<string, string> $orders */
    public function setOrdersBy(array $orders): self
    {
        $this->orderBy->setOrders($orders);

        return $this;
    }
}
