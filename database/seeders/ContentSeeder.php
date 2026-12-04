<?php

namespace Database\Seeders;

use App\Models\Achievement;
use App\Models\Activity;
use App\Models\Category;
use App\Models\GameMode;
use App\Models\MapRegion;
use App\Models\Phase;
use App\Models\Question;
use App\Models\RegionCuriosity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Conteúdo pedagógico do AmeriMapa (idempotente: rodar de novo não duplica).
 *
 *  - 3 regiões das Américas e 35 países (com capital, idioma, curiosidades e pino do mapa físico)
 *  - Brasil detalhado (RN22): 5 regiões e 27 unidades federativas com capital, sigla e curiosidades
 *  - 6 fases, 4 modos (Treino, Competição, Curiosidades e Sala de Aula), ~200 perguntas fácil→difícil
 *
 * Pinos (RN19): "<placa MPR121>:<eletrodo>". Placas 5A–5D ficam no barramento I2C 0 do ESP32 e
 * 5E–5H no barramento I2C 1 (mesmos endereços 0x5A–0x5D). A ordem abaixo define os pinos —
 * os 35 países mantêm os mesmos pinos da API original.
 */
class ContentSeeder extends Seeder
{
    public const REGIONS = [
        'América do Norte' => ['Formada por Canadá, Estados Unidos e México.', ['A América do Norte tem só 3 países, mas eles ocupam uma área enorme: o Canadá e os Estados Unidos estão entre os maiores países do mundo.']],
        'América Central' => ['O istmo que liga as Américas do Norte e do Sul e as ilhas do Mar do Caribe.', ['A América Central tem 20 países: 7 no istmo continental e 13 nas ilhas do Caribe.']],
        'América do Sul' => ['O subcontinente ao sul das Américas, com 12 países.', ['A Floresta Amazônica, a maior floresta tropical do mundo, fica na América do Sul.', 'A Cordilheira dos Andes, a maior cadeia de montanhas das Américas, atravessa todo o oeste da América do Sul.']],
    ];

    /** [iso, nome, região, capital, idioma, dificuldade, [curiosidades]] — a ordem define os pinos 5A:00… */
    public const COUNTRIES = [
        ['CAN', 'Canadá', 'América do Norte', 'Ottawa', 'inglês e francês', 'EASY', ['É o maior país das Américas em área.', 'Tem o litoral mais extenso do mundo, banhado por três oceanos.']],
        ['USA', 'Estados Unidos', 'América do Norte', 'Washington, D.C.', 'inglês', 'EASY', ['É formado por 50 estados.', 'A Estátua da Liberdade, em Nova York, foi um presente da França.']],
        ['MEX', 'México', 'América do Norte', 'Cidade do México', 'espanhol', 'EASY', ['A Cidade do México foi construída sobre Tenochtitlán, a antiga capital dos astecas.', 'A pirâmide de Chichén Itzá foi construída pelos maias.']],
        ['BLZ', 'Belize', 'América Central', 'Belmopan', 'inglês', 'MEDIUM', ['É o único país da América Central continental com o inglês como língua oficial.', 'Tem a segunda maior barreira de corais do mundo.']],
        ['GTM', 'Guatemala', 'América Central', 'Cidade da Guatemala', 'espanhol', 'MEDIUM', ['Em Tikal ficam algumas das maiores pirâmides construídas pelos maias.', 'A moeda do país se chama quetzal, o nome de uma ave colorida.']],
        ['HND', 'Honduras', 'América Central', 'Tegucigalpa', 'espanhol', 'MEDIUM', ['Abriga as ruínas maias de Copán, famosas por suas esculturas.']],
        ['SLV', 'El Salvador', 'América Central', 'San Salvador', 'espanhol', 'MEDIUM', ['É o menor país da América Central continental.', 'É conhecido como a "terra dos vulcões".']],
        ['NIC', 'Nicarágua', 'América Central', 'Manágua', 'espanhol', 'MEDIUM', ['É o maior país da América Central continental.', 'O Lago Nicarágua é o maior lago da América Central.']],
        ['CRI', 'Costa Rica', 'América Central', 'San José', 'espanhol', 'MEDIUM', ['Aboliu o seu exército em 1948.', 'É famosa pela enorme variedade de animais e plantas.']],
        ['PAN', 'Panamá', 'América Central', 'Cidade do Panamá', 'espanhol', 'MEDIUM', ['O Canal do Panamá liga o Oceano Atlântico ao Oceano Pacífico.']],
        ['CUB', 'Cuba', 'América Central', 'Havana', 'espanhol', 'EASY', ['É a maior ilha do Caribe.']],
        ['JAM', 'Jamaica', 'América Central', 'Kingston', 'inglês', 'MEDIUM', ['É a terra do reggae e do músico Bob Marley.', 'O velocista Usain Bolt nasceu na Jamaica.']],
        ['HTI', 'Haiti', 'América Central', 'Porto Príncipe', 'francês e crioulo haitiano', 'MEDIUM', ['Foi o primeiro país da América Latina a conquistar a independência, em 1804.', 'Divide a ilha de Hispaniola com a República Dominicana.']],
        ['DOM', 'República Dominicana', 'América Central', 'Santo Domingo', 'espanhol', 'MEDIUM', ['Santo Domingo é uma das cidades mais antigas fundadas por europeus nas Américas.']],
        ['BHS', 'Bahamas', 'América Central', 'Nassau', 'inglês', 'MEDIUM', ['É um arquipélago com centenas de ilhas e ilhotas.', 'Na região de Exuma existe uma praia famosa pelos porcos que nadam no mar.']],
        ['TTO', 'Trindade e Tobago', 'América Central', 'Porto de Espanha', 'inglês', 'HARD', ['O steelpan, um tambor feito de barril de aço, foi inventado lá.']],
        ['BRB', 'Barbados', 'América Central', 'Bridgetown', 'inglês', 'HARD', ['É a ilha mais a leste do Caribe.', 'A cantora Rihanna nasceu em Barbados.']],
        ['LCA', 'Santa Lúcia', 'América Central', 'Castries', 'inglês', 'HARD', ['Os Pitons, dois picos vulcânicos, são Patrimônio Mundial da UNESCO.']],
        ['GRD', 'Granada', 'América Central', 'Saint George\'s', 'inglês', 'HARD', ['É chamada de "ilha das especiarias" e tem uma noz-moscada desenhada na bandeira.']],
        ['VCT', 'São Vicente e Granadinas', 'América Central', 'Kingstown', 'inglês', 'HARD', ['É formado pela ilha de São Vicente e por cerca de 30 ilhas menores, as Granadinas.']],
        ['ATG', 'Antígua e Barbuda', 'América Central', 'Saint John\'s', 'inglês', 'HARD', ['Dizem que Antígua tem 365 praias, uma para cada dia do ano.']],
        ['DMA', 'Dominica', 'América Central', 'Roseau', 'inglês', 'HARD', ['É chamada de "ilha da natureza" e tem um lago de água fervente.']],
        ['KNA', 'São Cristóvão e Neves', 'América Central', 'Basseterre', 'inglês', 'HARD', ['É o menor país das Américas, em área e em população.']],
        ['BRA', 'Brasil', 'América do Sul', 'Brasília', 'português', 'EASY', ['É o maior país da América do Sul e o único das Américas que fala português.', 'A maior parte da Floresta Amazônica fica no Brasil.']],
        ['ARG', 'Argentina', 'América do Sul', 'Buenos Aires', 'espanhol', 'EASY', ['O Aconcágua, a montanha mais alta das Américas, fica na Argentina.', 'O tango nasceu em Buenos Aires.']],
        ['CHL', 'Chile', 'América do Sul', 'Santiago', 'espanhol', 'EASY', ['É um país longo e estreito, entre a Cordilheira dos Andes e o Oceano Pacífico.', 'O Deserto do Atacama é um dos lugares mais secos do planeta.']],
        ['URY', 'Uruguai', 'América do Sul', 'Montevidéu', 'espanhol', 'MEDIUM', ['Sediou e venceu a primeira Copa do Mundo de futebol, em 1930.']],
        ['PRY', 'Paraguai', 'América do Sul', 'Assunção', 'espanhol e guarani', 'MEDIUM', ['O guarani, uma língua indígena, é oficial junto com o espanhol.', 'Divide com o Brasil a Usina de Itaipu.']],
        ['BOL', 'Bolívia', 'América do Sul', 'Sucre', 'espanhol e dezenas de línguas indígenas', 'MEDIUM', ['O Salar de Uyuni é o maior deserto de sal do mundo.', 'Sucre é a capital constitucional e La Paz é a sede do governo.']],
        ['PER', 'Peru', 'América do Sul', 'Lima', 'espanhol, quíchua e aimará', 'EASY', ['Machu Picchu, a cidade dos incas, fica no Peru.', 'Divide com a Bolívia o Lago Titicaca.']],
        ['ECU', 'Equador', 'América do Sul', 'Quito', 'espanhol', 'MEDIUM', ['O nome vem da linha do Equador, que passa pelo país.', 'As Ilhas Galápagos, famosas pelas tartarugas gigantes, pertencem ao Equador.']],
        ['COL', 'Colômbia', 'América do Sul', 'Bogotá', 'espanhol', 'EASY', ['Tem litoral no Oceano Pacífico e no Mar do Caribe.', 'É o maior produtor de esmeraldas do mundo.']],
        ['VEN', 'Venezuela', 'América do Sul', 'Caracas', 'espanhol', 'EASY', ['O Salto Ángel é a cachoeira mais alta do mundo.']],
        ['GUY', 'Guiana', 'América do Sul', 'Georgetown', 'inglês', 'MEDIUM', ['É o único país da América do Sul com o inglês como língua oficial.']],
        ['SUR', 'Suriname', 'América do Sul', 'Paramaribo', 'holandês', 'MEDIUM', ['É o menor país da América do Sul e o único que tem o holandês como língua oficial.']],
    ];

    public const BRAZIL_REGIONS = [
        'Norte' => ['BRR-N', 'A maior região do Brasil, onde fica a maior parte da Floresta Amazônica.'],
        'Nordeste' => ['BRR-NE', 'É a região com mais estados: nove! Tem um litoral cheio de praias.'],
        'Centro-Oeste' => ['BRR-CO', 'Abriga Brasília, a capital do país, e boa parte do Pantanal.'],
        'Sudeste' => ['BRR-SE', 'É a região mais populosa do Brasil.'],
        'Sul' => ['BRR-S', 'É a região mais fria do Brasil; em algumas cidades pode até nevar.'],
    ];

    /** [UF, nome, região, capital, dificuldade, curiosidade] — a ordem define os pinos 5C:11 em diante */
    public const STATES = [
        ['AC', 'Acre', 'Norte', 'Rio Branco', 'HARD', 'Fica no extremo oeste do Brasil e passou a ser brasileiro pelo Tratado de Petrópolis, em 1903.'],
        ['AP', 'Amapá', 'Norte', 'Macapá', 'HARD', 'A linha do Equador passa pela capital, Macapá, no monumento Marco Zero.'],
        ['AM', 'Amazonas', 'Norte', 'Manaus', 'EASY', 'É o maior estado do Brasil. Perto de Manaus acontece o Encontro das Águas dos rios Negro e Solimões.'],
        ['PA', 'Pará', 'Norte', 'Belém', 'MEDIUM', 'Belém é famosa pelo Círio de Nazaré e pelo açaí.'],
        ['RO', 'Rondônia', 'Norte', 'Porto Velho', 'HARD', 'Lá foi construída a histórica Estrada de Ferro Madeira-Mamoré.'],
        ['RR', 'Roraima', 'Norte', 'Boa Vista', 'HARD', 'O Monte Roraima, uma montanha com o topo plano, fica na fronteira com a Venezuela e a Guiana.'],
        ['TO', 'Tocantins', 'Norte', 'Palmas', 'HARD', 'É o estado mais novo do Brasil, criado em 1988. Lá fica o Jalapão, com suas dunas douradas.'],
        ['AL', 'Alagoas', 'Nordeste', 'Maceió', 'HARD', 'É famoso pelas piscinas naturais de água morna e cristalina.'],
        ['BA', 'Bahia', 'Nordeste', 'Salvador', 'EASY', 'Salvador foi a primeira capital do Brasil.'],
        ['CE', 'Ceará', 'Nordeste', 'Fortaleza', 'MEDIUM', 'Jericoacoara, com dunas e lagoas, é uma das praias mais famosas do país.'],
        ['MA', 'Maranhão', 'Nordeste', 'São Luís', 'MEDIUM', 'São Luís foi fundada por franceses. Lá ficam os Lençóis Maranhenses, dunas com lagoas azuis.'],
        ['PB', 'Paraíba', 'Nordeste', 'João Pessoa', 'HARD', 'A Ponta do Seixas, em João Pessoa, é o ponto mais a leste das Américas.'],
        ['PE', 'Pernambuco', 'Nordeste', 'Recife', 'MEDIUM', 'O arquipélago de Fernando de Noronha pertence a Pernambuco. O frevo nasceu no Recife.'],
        ['PI', 'Piauí', 'Nordeste', 'Teresina', 'HARD', 'No Parque Nacional Serra da Capivara há pinturas rupestres muito antigas.'],
        ['RN', 'Rio Grande do Norte', 'Nordeste', 'Natal', 'HARD', 'Em Pirangi fica o maior cajueiro do mundo.'],
        ['SE', 'Sergipe', 'Nordeste', 'Aracaju', 'HARD', 'É o menor estado do Brasil.'],
        ['DF', 'Distrito Federal', 'Centro-Oeste', 'Brasília', 'EASY', 'Brasília, a capital do Brasil, foi inaugurada em 1960 e projetada por Lúcio Costa e Oscar Niemeyer.'],
        ['GO', 'Goiás', 'Centro-Oeste', 'Goiânia', 'MEDIUM', 'A Chapada dos Veadeiros tem cachoeiras e rochas muito antigas.'],
        ['MT', 'Mato Grosso', 'Centro-Oeste', 'Cuiabá', 'MEDIUM', 'Parte do Pantanal, uma das maiores áreas alagadas do planeta, fica em Mato Grosso.'],
        ['MS', 'Mato Grosso do Sul', 'Centro-Oeste', 'Campo Grande', 'MEDIUM', 'A cidade de Bonito é famosa pelos rios de água cristalina.'],
        ['ES', 'Espírito Santo', 'Sudeste', 'Vitória', 'MEDIUM', 'A capital, Vitória, fica em uma ilha.'],
        ['MG', 'Minas Gerais', 'Sudeste', 'Belo Horizonte', 'EASY', 'Tem cidades históricas como Ouro Preto e é a terra do pão de queijo.'],
        ['RJ', 'Rio de Janeiro', 'Sudeste', 'Rio de Janeiro', 'EASY', 'O Cristo Redentor é uma das Sete Maravilhas do Mundo Moderno.'],
        ['SP', 'São Paulo', 'Sudeste', 'São Paulo', 'EASY', 'É o estado mais populoso do Brasil.'],
        ['PR', 'Paraná', 'Sul', 'Curitiba', 'EASY', 'As Cataratas do Iguaçu ficam na fronteira com a Argentina.'],
        ['RS', 'Rio Grande do Sul', 'Sul', 'Porto Alegre', 'EASY', 'É o estado mais ao sul do Brasil, terra do chimarrão.'],
        ['SC', 'Santa Catarina', 'Sul', 'Florianópolis', 'MEDIUM', 'Grande parte da capital, Florianópolis, fica em uma ilha.'],
    ];

    /** Desafios baseados nas curiosidades: [enunciado, resposta (nome da região), dificuldade] */
    public const CHALLENGES = [
        ['Encontre o maior país das Américas em área', 'Canadá', 'EASY'],
        ['Encontre o país da Estátua da Liberdade', 'Estados Unidos', 'EASY'],
        ['Encontre a maior ilha do Caribe', 'Cuba', 'EASY'],
        ['Encontre o estado onde fica o Cristo Redentor', 'Rio de Janeiro', 'EASY'],
        ['Encontre a unidade federativa onde fica a capital do Brasil', 'Distrito Federal', 'EASY'],
        ['Encontre o país onde fica Machu Picchu', 'Peru', 'MEDIUM'],
        ['Encontre o país do Deserto do Atacama', 'Chile', 'MEDIUM'],
        ['Encontre o país cortado por um canal que liga o Atlântico ao Pacífico', 'Panamá', 'MEDIUM'],
        ['Encontre o país dono das Ilhas Galápagos', 'Equador', 'MEDIUM'],
        ['Encontre a terra do reggae', 'Jamaica', 'MEDIUM'],
        ['Encontre o país construído sobre a antiga capital dos astecas', 'México', 'MEDIUM'],
        ['Encontre o país que divide a Usina de Itaipu com o Brasil', 'Paraguai', 'MEDIUM'],
        ['Encontre o estado das Cataratas do Iguaçu', 'Paraná', 'MEDIUM'],
        ['Encontre o estado do Encontro das Águas', 'Amazonas', 'MEDIUM'],
        ['Encontre o estado da primeira capital do Brasil', 'Bahia', 'MEDIUM'],
        ['Encontre o estado de Fernando de Noronha', 'Pernambuco', 'MEDIUM'],
        ['Encontre o estado de Ouro Preto e do pão de queijo', 'Minas Gerais', 'MEDIUM'],
        ['Encontre o estado de Bonito e seus rios cristalinos', 'Mato Grosso do Sul', 'MEDIUM'],
        ['Encontre o país do Salar de Uyuni', 'Bolívia', 'HARD'],
        ['Encontre o país onde fica o Aconcágua', 'Argentina', 'HARD'],
        ['Encontre o país que venceu a primeira Copa do Mundo, em 1930', 'Uruguai', 'HARD'],
        ['Encontre o país do Salto Ángel', 'Venezuela', 'HARD'],
        ['Encontre o maior produtor de esmeraldas do mundo', 'Colômbia', 'HARD'],
        ['Encontre o único país da América do Sul que fala holandês', 'Suriname', 'HARD'],
        ['Encontre o único país da América do Sul que fala inglês', 'Guiana', 'HARD'],
        ['Encontre o país que aboliu o exército em 1948', 'Costa Rica', 'HARD'],
        ['Encontre a "ilha das especiarias"', 'Granada', 'HARD'],
        ['Encontre o país das 365 praias', 'Antígua e Barbuda', 'HARD'],
        ['Encontre o país das pirâmides maias de Tikal', 'Guatemala', 'HARD'],
        ['Encontre o menor país das Américas', 'São Cristóvão e Neves', 'HARD'],
        ['Encontre o estado mais novo do Brasil', 'Tocantins', 'HARD'],
        ['Encontre o estado dos Lençóis Maranhenses', 'Maranhão', 'HARD'],
        ['Encontre o estado do ponto mais a leste das Américas', 'Paraíba', 'HARD'],
        ['Encontre o estado do Monte Roraima', 'Roraima', 'HARD'],
        ['Encontre o menor estado do Brasil', 'Sergipe', 'HARD'],
        ['Encontre o estado onde a linha do Equador passa pela capital', 'Amapá', 'HARD'],
        ['Encontre o estado da Serra da Capivara', 'Piauí', 'HARD'],
    ];

    private int $audioTrack = 100;

    /** Banco oficial da equipe (docs/AMERIMAPA-Frases.docx): pergunta, resposta e curiosidade de cada local. */
    private array $bank;

    public static function bank(): array
    {
        return require database_path('seeders/data/banco_perguntas.php');
    }

    public function run(): void
    {
        $this->bank = self::bank();

        DB::transaction(function () {
            $categories = $this->categories();
            $phases = $this->phases();
            $this->modes();
            $regions = $this->regions();
            $this->questions($regions, $phases, $categories);
            $this->achievements();
            $this->activities($regions, $phases);
        });
    }

    /** "<placa>:<eletrodo>" — índice 37 -> "5D:01". 8 placas x 12 eletrodos = 96 áreas. */
    public static function pinForIndex(int $index): string
    {
        $boards = ['5A', '5B', '5C', '5D', '5E', '5F', '5G', '5H'];

        return $boards[intdiv($index, 12)].':'.str_pad((string) ($index % 12), 2, '0', STR_PAD_LEFT);
    }

    private function categories(): array
    {
        $ids = [];
        foreach ([
            'Regiões' => 'Grandes regiões das Américas e do Brasil.',
            'Países' => 'Localizar países no mapa.',
            'Capitais' => 'Capitais dos países.',
            'Estados do Brasil' => 'Localizar as unidades federativas do Brasil.',
            'Capitais do Brasil' => 'Capitais dos estados brasileiros.',
            'Curiosidades' => 'Perguntas baseadas em curiosidades e cultura.',
        ] as $name => $description) {
            $ids[$name] = Category::query()->updateOrCreate(['name' => $name], ['description' => $description])->id;
        }

        return $ids;
    }

    private function phases(): array
    {
        $ids = [];
        foreach ([
            [1, 'Regiões', 'As 3 regiões das Américas e as 5 regiões do Brasil.', 0],
            [2, 'Países das Américas', 'Encontre os 35 países no mapa.', 30],
            [3, 'Perguntas das Américas', 'O banco oficial de perguntas sobre os 35 países.', 50],
            [4, 'Estados do Brasil', 'Encontre as 27 unidades federativas.', 50],
            [5, 'Perguntas do Brasil', 'O banco oficial de perguntas sobre os 27 estados.', 60],
            [6, 'Grandes desafios', 'Curiosidades para quem já é craque.', 80],
        ] as [$number, $title, $description, $min]) {
            $ids[$number] = Phase::query()->updateOrCreate(['number' => $number], [
                'title' => $title, 'description' => $description, 'min_unlock_score' => $min,
            ])->id;
        }

        return $ids;
    }

    private function modes(): void
    {
        $modes = [
            // code, nome, descrição, tempo?, limite, tentativas, perguntas, pontua?, bônus vel., bônus seq.
            ['TRAINING', 'Treino', 'Pratique sem pressa: tentativas ilimitadas, sem pontuação competitiva e com curiosidade a cada acerto.', false, null, null, 10, false, false, false],
            ['CHALLENGE', 'Competição', 'Vale pontos e ranking! 30 segundos por pergunta, 2 tentativas, bônus de velocidade e de sequência.', true, 30, 2, 10, true, true, true],
            ['EXPLORATION', 'Curiosidades', 'Toque em qualquer país ou estado (no mapa tátil ou na tela) e descubra curiosidades.', false, null, null, null, false, false, false],
            ['CLASSROOM', 'Sala de Aula', 'Competição conduzida pelo professor com a turma toda: 40 segundos por pergunta.', true, 40, 1, 10, true, false, true],
        ];
        foreach ($modes as [$code, $name, $desc, $timed, $limit, $attempts, $perMatch, $scored, $speed, $streak]) {
            $desc = $this->bank['modos'][$code]['Frase de apresentação'] ?? $desc;
            GameMode::query()->updateOrCreate(['code' => $code], [
                'name' => $name, 'description' => $desc, 'is_timed' => $timed, 'time_limit_seconds' => $limit,
                'max_attempts' => $attempts, 'questions_per_match' => $perMatch, 'is_scored' => $scored,
                'speed_bonus' => $speed, 'streak_bonus' => $streak,
            ]);
        }
        // O modo QUIZ da versão anterior foi substituído pela Competição.
        GameMode::query()->where('code', 'QUIZ')->whereDoesntHave('matches')->delete();
    }

    private function curiosities(int $regionId, array $texts): void
    {
        RegionCuriosity::query()->where('region_id', $regionId)->delete();
        foreach (array_values($texts) as $i => $text) {
            RegionCuriosity::query()->create(['region_id' => $regionId, 'text' => $text, 'sort_order' => $i]);
        }
    }

    private function regions(): array
    {
        $ids = [];
        foreach (self::REGIONS as $name => [$description, $facts]) {
            $ids[$name] = MapRegion::query()->updateOrCreate(['name' => $name, 'parent_id' => null], ['type' => 'REGION', 'short_description' => $description])->id;
            $this->curiosities($ids[$name], $facts);
        }
        MapRegion::query()->where('name', 'Caribe')->whereNull('parent_id')->doesntHave('children')->delete();

        $pin = 0;
        foreach (self::COUNTRIES as [$iso, $name, $region, $capital, $language, , $facts]) {
            $ids[$name] = MapRegion::query()->updateOrCreate(['iso_code' => $iso], [
                'name' => $name, 'type' => 'COUNTRY', 'parent_id' => $ids[$region], 'hardware_pin' => self::pinForIndex($pin++),
                'abbreviation' => $iso, 'capital' => $capital, 'language' => $language,
                'short_description' => "Capital: {$capital}. Idioma oficial: {$language}.", 'info' => $facts[0],
            ])->id;
            $official = $this->bank['locais'][$name][2] ?? null;
            $this->curiosities($ids[$name], $official ? [$official] : $facts);
            MapRegion::query()->whereKey($ids[$name])->update(['info' => $official ?? $facts[0]]);
        }

        // Códigos das regiões do Brasil: BRR-* (não podem colidir com as UFs BR-*; ex.: BR-SE é Sergipe)
        foreach (self::BRAZIL_REGIONS as $name => [$code, $fact]) {
            $ids['BR:'.$name] = MapRegion::query()->updateOrCreate(['iso_code' => $code], [
                'name' => 'Região '.$name, 'type' => 'REGION', 'parent_id' => $ids['Brasil'],
                'short_description' => $fact, 'info' => $fact,
            ])->id;
            $this->curiosities($ids['BR:'.$name], [$fact]);
        }

        foreach (self::STATES as [$uf, $name, $region, $capital, , $fact]) {
            $ids[$name] = MapRegion::query()->updateOrCreate(['iso_code' => 'BR-'.$uf], [
                'name' => $name, 'type' => 'STATE', 'parent_id' => $ids['BR:'.$region], 'hardware_pin' => self::pinForIndex($pin++),
                'abbreviation' => $uf, 'capital' => $capital, 'language' => 'português',
                'short_description' => "{$uf} · Capital: {$capital}. Região {$region}.", 'info' => $fact,
            ])->id;
            $official = $this->bank['locais'][$name][2] ?? $fact;
            $this->curiosities($ids[$name], [$official]);
            MapRegion::query()->whereKey($ids[$name])->update(['info' => $official]);
        }

        return $ids;
    }

    private function question(string $prompt, string $difficulty, int $regionId, int $phaseId, int $categoryId): void
    {
        $q = Question::query()->firstOrNew(['prompt' => $prompt, 'phase_id' => $phaseId]);
        $q->fill(['difficulty' => $difficulty, 'answer_region_id' => $regionId, 'category_id' => $categoryId, 'is_active' => true]);
        if (! $q->exists) {
            $q->audio_path = sprintf('mp3/%04d.mp3', $this->audioTrack);
        }
        $this->audioTrack++;
        $q->save();
    }

    public static function find(string $name): string
    {
        $article = match (true) {
            in_array($name, ['Estados Unidos'], true) => 'os ',
            in_array($name, ['Bahamas'], true) => 'as ',
            in_array($name, ['Argentina', 'Bolívia', 'Colômbia', 'Venezuela', 'Guiana', 'Guatemala', 'Nicarágua', 'Costa Rica', 'Jamaica', 'República Dominicana', 'Dominica', 'América do Norte', 'América Central', 'América do Sul', 'Bahia', 'Paraíba'], true) => 'a ',
            str_starts_with($name, 'Região') => 'a ',
            in_array($name, ['Belize', 'Cuba', 'Honduras', 'Barbados', 'Trindade e Tobago', 'El Salvador', 'São Cristóvão e Neves', 'São Vicente e Granadinas', 'Granada', 'Santa Lúcia', 'Antígua e Barbuda', 'Alagoas', 'Rondônia', 'Roraima', 'Sergipe', 'Goiás', 'Mato Grosso', 'Mato Grosso do Sul', 'Minas Gerais', 'Pernambuco', 'Santa Catarina', 'São Paulo', 'Tocantins'], true) => '',
            default => 'o ',
        };

        return 'Encontre '.$article.$name;
    }

    private function questions(array $regions, array $phases, array $categories): void
    {
        foreach (array_keys(self::REGIONS) as $name) {
            $this->question(self::find($name), 'EASY', $regions[$name], $phases[1], $categories['Regiões']);
        }
        foreach (array_keys(self::BRAZIL_REGIONS) as $name) {
            $this->question(self::find('Região '.$name).' do Brasil', $name === 'Norte' || $name === 'Sul' ? 'EASY' : 'MEDIUM', $regions['BR:'.$name], $phases[1], $categories['Regiões']);
        }
        foreach (self::COUNTRIES as [, $name, , , , $difficulty]) {
            $this->question(self::find($name), $difficulty, $regions[$name], $phases[2], $categories['Países']);
        }
        $official3 = [];
        foreach (self::COUNTRIES as [, $name, , , , $difficulty]) {
            $prompt = $this->bank['locais'][$name][0];
            $official3[] = $prompt;
            $this->question($prompt, $difficulty, $regions[$name], $phases[3], $categories['Capitais']);
        }
        $this->retireOld($phases[3], $official3);
        foreach (self::STATES as [$uf, $name, , , $difficulty]) {
            $this->question(self::find($name)." ({$uf})", $difficulty, $regions[$name], $phases[4], $categories['Estados do Brasil']);
        }
        $official5 = [];
        foreach (self::STATES as [, $name, , , $difficulty]) {
            $prompt = $this->bank['locais'][$name][0];
            $official5[] = $prompt;
            $this->question($prompt, $difficulty, $regions[$name], $phases[5], $categories['Capitais do Brasil']);
        }
        $this->retireOld($phases[5], $official5);
        foreach (self::CHALLENGES as [$prompt, $answer, $difficulty]) {
            $this->question($prompt, $difficulty, $regions[$answer], $phases[6], $categories['Curiosidades']);
        }
    }

    /** Perguntas antigas da fase que não estão mais no banco oficial: apaga (ou desativa, se já foram jogadas). */
    private function retireOld(int $phaseId, array $keep): void
    {
        Question::query()->where('phase_id', $phaseId)->whereNotIn('prompt', $keep)->get()
            ->each(fn (Question $q) => $q->answers()->exists() ? $q->update(['is_active' => false]) : $q->delete());
    }

    private function achievements(): void
    {
        $list = [
            ['EXPLORADOR', 'Explorador', 'Complete 3 atividades', 'compass', 'orange', 'MATCHES_COMPLETED', 3],
            ['GEOGRAFO', 'Geógrafo', 'Alcance 1.000 pontos', 'globe', 'blue', 'TOTAL_POINTS', 1000],
            ['CAPITAO', 'Capitão', 'Acerte 10 perguntas seguidas', 'crown', 'green', 'BEST_STREAK', 10],
            ['CURIOSO', 'Curioso', 'Explore 5 países', 'search', 'yellow', 'COUNTRIES_EXPLORED', 5],
            ['DESBRAVADOR', 'Desbravador', 'Conheça as 3 regiões das Américas', 'book', 'purple', 'REGIONS_EXPLORED', 3],
            ['BRASILEIRINHO', 'Brasileirinho', 'Conheça 10 estados do Brasil', 'flag', 'teal', 'STATES_EXPLORED', 10],
            ['MESTRE_MAPAS', 'Mestre dos mapas', 'Conclua as 6 fases do jogo', 'pin', 'red', 'PHASES_COMPLETED', 6],
        ];
        foreach ($list as $i => [$code, $name, $desc, $icon, $color, $rule, $target]) {
            Achievement::query()->updateOrCreate(['code' => $code], [
                'name' => $name, 'description' => $desc, 'icon' => $icon, 'color' => $color,
                'rule' => $rule, 'target' => $target, 'sort_order' => $i + 1,
            ]);
        }
    }

    /** Missões gerais (sem turma): visíveis para todos os alunos e visitantes. */
    private function activities(array $regions, array $phases): void
    {
        $competition = GameMode::byCode('CHALLENGE')->id;
        $byRegion = fn (string $region, array $phaseNumbers) => Question::query()
            ->whereIn('phase_id', array_map(fn ($n) => $phases[$n], $phaseNumbers))
            ->whereIn('answer_region_id', MapRegion::query()->find($regions[$region])->subtreeIds())
            ->pluck('id')->all();
        $phase = fn (int $n) => Question::query()->where('phase_id', $phases[$n])->pluck('id')->all();

        $list = [
            ['Regiões das Américas e do Brasil', 'Encontre as grandes regiões no mapa tátil.', 1, null, 'globe', 3, 50, $phase(1)],
            ['América do Sul: países e capitais', 'Encontre os países no mapa tátil.', 2, 'América do Sul', 'map', 5, 100, $byRegion('América do Sul', [2, 3])],
            ['América do Norte e Central', 'Localize os países do norte, do istmo e do Caribe.', 2, null, 'compass', 6, 120, array_merge($byRegion('América do Norte', [2]), $byRegion('América Central', [2]))],
            ['Perguntas das Américas', 'Capitais e características dos 35 países.', 3, null, 'flag', 8, 150, $phase(3)],
            ['Estados do Brasil', 'Encontre as 27 unidades federativas.', 4, 'Brasil', 'pin', 8, 150, $phase(4)],
            ['Perguntas do Brasil', 'Capitais e características dos 27 estados.', 5, 'Brasil', 'star', 8, 150, $phase(5)],
            ['Grandes desafios', 'Curiosidades das Américas para quem já é craque.', 6, null, 'trophy', 10, 200, $phase(6)],
        ];
        foreach ($list as [$title, $desc, $phaseNumber, $focus, $icon, $minutes, $reward, $questionIds]) {
            $activity = Activity::query()->updateOrCreate(['title' => $title, 'school_class_id' => null], [
                'description' => $desc, 'phase_id' => $phases[$phaseNumber], 'mode_id' => $competition,
                'focus_region_id' => $focus ? $regions[$focus] : null, 'icon' => $icon,
                'estimated_minutes' => $minutes, 'reward_points' => $reward, 'is_active' => true,
            ]);
            $activity->questions()->sync($questionIds);
        }
        Activity::query()->whereNull('school_class_id')->whereIn('title', ['Regiões da América', 'Ilhas do Caribe', 'Capitais das Américas', 'Capitais do Brasil'])->doesntHave('matches')->delete();
    }
}
